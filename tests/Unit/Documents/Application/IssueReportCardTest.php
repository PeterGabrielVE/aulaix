<?php

use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\IssueFinalReport\IssueFinalReportCommand;
use AulaX\Documents\Application\IssueFinalReport\IssueFinalReportHandler;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportCommand;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportHandler;
use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Tests\Fixtures\Audit\RecordingAuditTrail;
use Tests\Fixtures\Documents\FakeAcademicFacts;
use Tests\Fixtures\Documents\FakeDocumentPermissions;
use Tests\Fixtures\Documents\FakeEvaluationFacts;
use Tests\Fixtures\Documents\FakeInstitutionFacts;
use Tests\Fixtures\Documents\FakePdfRenderer;
use Tests\Fixtures\Documents\FakeQrCodeGenerator;
use Tests\Fixtures\Documents\FakeStudentRecordFacts;
use Tests\Fixtures\Documents\InMemoryDocumentStorage;
use Tests\Fixtures\Documents\InMemoryIssuedDocumentRepository;
use Tests\Fixtures\Shared\FixedClock;
use Tests\Fixtures\Shared\InlineTransactionManager;

/**
 * SPEC-012 DOC-R01.1 – R01.6, R02.1 – R02.4, R05, R07.1, R08.2, R08.3, R09,
 * NF01, NF02: issuing term and final report cards across Inicial, Primaria and
 * Media General.
 */
beforeEach(function () {
    $this->repo = new InMemoryIssuedDocumentRepository;
    $this->storage = new InMemoryDocumentStorage;
    $this->renderer = new FakePdfRenderer;
    $this->qr = new FakeQrCodeGenerator;
    $this->institution = new FakeInstitutionFacts;
    $this->academic = new FakeAcademicFacts;
    $this->students = new FakeStudentRecordFacts;
    $this->evaluation = new FakeEvaluationFacts;
    $this->permissions = new FakeDocumentPermissions;
    $this->transactions = new InlineTransactionManager;
    $this->audit = new RecordingAuditTrail($this->transactions);
    $this->clock = new FixedClock(new DateTimeImmutable('2026-11-27 10:00:00'));

    $this->academic->sections['1:10'] = [
        'id' => 10, 'schoolYearId' => 1, 'gradeCode' => 'media_1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'A',
    ];
    $this->students->students[5] = [
        'id' => 5, 'givenNames' => 'Ana María', 'familyNames' => 'Pérez Gómez', 'fullName' => 'Ana María Pérez Gómez',
        'identification' => 'V30123456', 'status' => 'active', 'latestWithdrawalDate' => null, 'latestWithdrawalReason' => null,
    ];
    $this->students->enrollments[5] = [[
        'enrollmentId' => 100, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'media_1', 'gradeName' => '1.er año',
        'level' => 'media_general', 'sectionLetter' => 'A', 'startsOn' => '2026-09-16', 'endsOn' => null, 'endReason' => null,
        'isCurrent' => true, 'outcome' => 'promoted', 'outcomeLabel' => 'Promovido', 'waitsToGraduate' => false, 'graduated' => false,
    ]];
    $this->evaluation->snapshots[5] = [
        'level' => 'media_general',
        'subjects' => [[
            'subject' => 'Matemática', 'term1' => '14', 'term2' => '15', 'term3' => '16', 'termScore' => '14',
            'finalScore' => '15', 'revision' => null, 'finalAfterRevision' => '15', 'failed' => false,
        ]],
        'pendings' => [],
        'primaryMarks' => [],
        'initialReports' => [],
    ];
});

function termReportHandler(): IssueTermReportHandler
{
    $t = test();

    return new IssueTermReportHandler(
        $t->repo, $t->storage, $t->renderer, $t->qr, $t->institution, $t->academic,
        $t->students, $t->evaluation, $t->permissions, $t->audit, $t->transactions, $t->clock,
    );
}

function finalReportHandler(): IssueFinalReportHandler
{
    $t = test();

    return new IssueFinalReportHandler(
        $t->repo, $t->storage, $t->renderer, $t->qr, $t->institution, $t->academic,
        $t->students, $t->evaluation, $t->permissions, $t->audit, $t->transactions, $t->clock,
    );
}

it('issues term and final reports only for closed terms, handles withdrawn students, enforces scope and audits without secrets', function () {
    // 1) Closed term 1 succeeds, stores PDF + IssuedDocument and audits without full code.
    $pdf = termReportHandler()(new IssueTermReportCommand(5, 1, 10, 1));
    $stored = $this->repo->byId(DocumentId::fromInt($pdf->documentId));

    expect($pdf->bytes)->toStartWith('%PDF-1.4')
        ->and($stored->kind)->toBe(DocumentKind::TermReport)
        ->and($stored->term)->toBe(1)
        ->and($stored->expiresAt)->toBeNull()
        ->and($this->storage->files)->toHaveCount(1)
        ->and($this->audit->types())->toBe(['documents.document.issued'])
        ->and(json_encode($this->audit->changesOf(0)))->not->toContain(str_replace('-', '', $this->renderer->reportCards[0]->verificationCodeFormatted));

    // 2) Open term 2 and final report while term 3 is not closed are refused (DOC-R01.4, R02.4).
    expect(fn () => termReportHandler()(new IssueTermReportCommand(5, 1, 10, 2)))
        ->toThrow(BusinessRuleViolation::class, 'Solo se pueden emitir boletas de lapsos cerrados.')
        ->and(fn () => finalReportHandler()(new IssueFinalReportCommand(5, 1, 10)))
        ->toThrow(BusinessRuleViolation::class, 'La boleta final solo se emite cuando el tercer lapso está cerrado.');

    // 3) Once term 3 closes, final report includes progression label (DOC-R02.1).
    $this->academic->termStatuses['1:3'] = 'closed';
    $finalPdf = finalReportHandler()(new IssueFinalReportCommand(5, 1, 10));
    expect($this->repo->byId(DocumentId::fromInt($finalPdf->documentId))->kind)->toBe(DocumentKind::FinalReport)
        ->and($this->renderer->reportCards[1]->progressionLabel)->toBe('Promovido');

    // 4) Student withdrawn after term 1 ended can still get term 1 report (DOC-R01.6).
    $this->students->enrollments[5][0]['isCurrent'] = false;
    $this->students->enrollments[5][0]['endsOn'] = '2026-12-20';
    $withdrawnPdf = termReportHandler()(new IssueTermReportCommand(5, 1, 10, 1));
    expect($withdrawnPdf->documentId)->toBeGreaterThan(0);

    // 5) Coordinator outside grade gets DocumentNotFound (DOC-R08.3).
    $this->permissions->hasFullScope = false;
    $this->academic->coordinated[1] = ['primaria_1'];
    expect(fn () => termReportHandler()(new IssueTermReportCommand(5, 1, 10, 1)))
        ->toThrow(DocumentNotFound::class);

    // 6) Without emitir-documentos gets AuthorizationDenied (DOC-R08.2).
    $this->permissions->canIssue = false;
    expect(fn () => termReportHandler()(new IssueTermReportCommand(5, 1, 10, 1)))
        ->toThrow(AuthorizationDenied::class);
});

it('cleans up the stored PDF when the transaction fails', function () {
    $this->repo->failOnSave = new RuntimeException('DB down');

    expect(fn () => termReportHandler()(new IssueTermReportCommand(5, 1, 10, 1)))
        ->toThrow(RuntimeException::class, 'DB down')
        ->and($this->storage->files)->toBe([]);
});
