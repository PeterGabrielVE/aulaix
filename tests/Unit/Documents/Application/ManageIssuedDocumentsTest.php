<?php

use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\DownloadDocument\DownloadDocumentQuery;
use AulaX\Documents\Application\DTO\DocumentHistoryFilters;
use AulaX\Documents\Application\ListDocuments\ListDocumentsQuery;
use AulaX\Documents\Application\ListDocuments\ListStudentDocumentsQuery;
use AulaX\Documents\Application\VoidDocument\VoidDocumentCommand;
use AulaX\Documents\Application\VoidDocument\VoidDocumentHandler;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\ValidityPeriod;
use AulaX\Documents\Domain\VerificationCode;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Tests\Fixtures\Audit\RecordingAuditTrail;
use Tests\Fixtures\Documents\FakeAcademicFacts;
use Tests\Fixtures\Documents\FakeDocumentPermissions;
use Tests\Fixtures\Documents\FakeInstitutionFacts;
use Tests\Fixtures\Documents\FakeStudentRecordFacts;
use Tests\Fixtures\Documents\InMemoryDocumentHistoryDirectory;
use Tests\Fixtures\Documents\InMemoryDocumentStorage;
use Tests\Fixtures\Documents\InMemoryIssuedDocumentRepository;
use Tests\Fixtures\Shared\FixedClock;
use Tests\Fixtures\Shared\InlineTransactionManager;

/**
 * SPEC-012 DOC-R05.3 – R05.5, R06.1 – R06.3, R08.2, R08.3, R09.1: listing,
 * re-downloading, voiding and Coordinator scope.
 */
beforeEach(function () {
    $this->repo = new InMemoryIssuedDocumentRepository;
    $this->storage = new InMemoryDocumentStorage;
    $this->history = new InMemoryDocumentHistoryDirectory($this->repo);
    $this->institution = new FakeInstitutionFacts;
    $this->institution->missingNotices = ['Falta configurar el código DEA del plantel.'];
    $this->academic = new FakeAcademicFacts;
    $this->students = new FakeStudentRecordFacts;
    $this->permissions = new FakeDocumentPermissions;
    $this->transactions = new InlineTransactionManager;
    $this->audit = new RecordingAuditTrail($this->transactions);
    $this->clock = new FixedClock(new DateTimeImmutable('2026-11-27 10:00:00'));

    $this->students->students[5] = [
        'id' => 5, 'givenNames' => 'Ana', 'familyNames' => 'Pérez', 'fullName' => 'Ana Pérez',
        'identification' => 'V30123456', 'status' => 'active', 'latestWithdrawalDate' => null, 'latestWithdrawalReason' => null,
    ];
    $this->students->enrollments[5] = [[
        'enrollmentId' => 100, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'media_1', 'gradeName' => '1.er año',
        'level' => 'media_general', 'sectionLetter' => 'A', 'startsOn' => '2026-09-16', 'endsOn' => null, 'endReason' => null,
        'isCurrent' => true, 'outcome' => null, 'outcomeLabel' => null, 'waitsToGraduate' => false, 'graduated' => false,
    ]];

    $path = $this->storage->store('%PDF-1.4 immutable-bytes');
    $this->docId = $this->repo->save(IssuedDocument::issue(
        studentId: 5,
        schoolYearId: 1,
        sectionId: 10,
        gradeCode: 'media_1',
        kind: DocumentKind::StudyCertificate,
        term: null,
        verificationCode: VerificationCode::generate(),
        pdfPath: $path,
        pdfSha256: hash('sha256', '%PDF-1.4 immutable-bytes'),
        pdfBytes: strlen('%PDF-1.4 immutable-bytes'),
        studentFullNameSnapshot: 'Ana Pérez',
        publicSummary: StudentPublicSummary::fromStudent('Ana', 'Pérez', 'V30123456'),
        institutionNameSnapshot: 'Colegio Norte',
        institutionDeaSnapshot: null,
        periodLabel: '2026-2027',
        issuedBy: 1,
        issuedAt: $this->clock->now,
        validity: ValidityPeriod::ofDays(90),
    ));
});

it('lists, re-downloads valid documents, voids with reason, blocks re-download when voided and scopes by Coordinator grades', function () {
    $list = new ListDocumentsQuery($this->history, $this->institution, $this->academic, $this->permissions, $this->clock);
    $studentDocs = new ListStudentDocumentsQuery($this->history, $this->institution, $this->academic, $this->students, $this->permissions, $this->clock);
    $download = new DownloadDocumentQuery($this->repo, $this->storage, $this->permissions, $this->academic);
    $void = new VoidDocumentHandler($this->repo, $this->permissions, $this->academic, $this->audit, $this->transactions, $this->clock);

    // Full scope sees the document and missing DEA notice, and re-downloads exact bytes.
    $index = $list(new DocumentHistoryFilters);
    expect($index->page->total)->toBe(1)
        ->and($index->missingNotices)->toBe(['Falta configurar el código DEA del plantel.'])
        ->and($studentDocs(5)->documents)->toHaveCount(1)
        ->and($download($this->docId->value)->bytes)->toBe('%PDF-1.4 immutable-bytes');

    // Coordinator outside media_1 sees empty history and gets 404 on download/void/student docs.
    $this->permissions->hasFullScope = false;
    $this->academic->coordinated[1] = ['primaria_2'];
    expect($list(new DocumentHistoryFilters)->page->total)->toBe(0)
        ->and(fn () => $studentDocs(5))->toThrow(DocumentNotFound::class)
        ->and(fn () => $download($this->docId->value))->toThrow(DocumentNotFound::class)
        ->and(fn () => $void(new VoidDocumentCommand($this->docId->value, 'Intento fuera de alcance')))->toThrow(DocumentNotFound::class);

    // Coordinator of media_1 voids the document -> audited, re-download blocked.
    $this->academic->coordinated[1] = ['media_1'];
    $void(new VoidDocumentCommand($this->docId->value, 'Se corrigió el apellido del estudiante'));

    expect($this->audit->types())->toBe(['documents.document.voided'])
        ->and(fn () => $download($this->docId->value))->toThrow(BusinessRuleViolation::class, 'No se puede descargar un documento anulado.')
        ->and(fn () => $void(new VoidDocumentCommand($this->docId->value, 'Segundo intento')))->toThrow(BusinessRuleViolation::class, 'Ese documento ya fue anulado.');

    // User without emitir-documentos gets AuthorizationDenied.
    $this->permissions->canIssue = false;
    expect(fn () => $list(new DocumentHistoryFilters))->toThrow(AuthorizationDenied::class);
});
