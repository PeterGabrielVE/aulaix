<?php

use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchCommand;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchHandler;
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
 * SPEC-012 DOC-R03.1 – R03.4, R07.1, R08.3, R09: section batch report card
 * issuance, unique QR per student, alphabetical order and atomic rollback.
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
    $this->students->sectionStudents['1:10'] = [
        ['studentId' => 1, 'givenNames' => 'Carlos', 'familyNames' => 'Blanco', 'fullName' => 'Carlos Blanco', 'identification' => 'V301', 'outcome' => 'promoted', 'outcomeLabel' => 'Promovido', 'graduated' => false],
        ['studentId' => 2, 'givenNames' => 'Ana', 'familyNames' => 'Pérez', 'fullName' => 'Ana Pérez', 'identification' => 'V302', 'outcome' => 'promoted', 'outcomeLabel' => 'Promovido', 'graduated' => false],
    ];
});

function batchHandler(): IssueSectionBatchHandler
{
    $t = test();

    return new IssueSectionBatchHandler(
        $t->repo, $t->storage, $t->renderer, $t->qr, $t->institution, $t->academic,
        $t->students, $t->evaluation, $t->permissions, $t->audit, $t->transactions, $t->clock,
    );
}

it('issues a consolidated PDF ordered alphabetically with one immutable record and unique QR per eligible student', function () {
    $batch = batchHandler()(new IssueSectionBatchCommand(1, 10, 1));

    expect($batch->documentCount)->toBe(2)
        ->and($batch->bytes)->toBe('%PDF-1.4 batch:Carlos Blanco|Ana Pérez')
        ->and($this->repo->documents)->toHaveCount(2)
        ->and($this->storage->files)->toHaveCount(2)
        ->and($this->repo->documents[1]->verificationCodeHash)->not->toBe($this->repo->documents[2]->verificationCodeHash)
        ->and($this->audit->types())->toBe(['documents.batch.issued']);

    // Open term is refused (DOC-R03.4).
    expect(fn () => batchHandler()(new IssueSectionBatchCommand(1, 10, 2)))
        ->toThrow(BusinessRuleViolation::class, 'Solo se pueden emitir boletas de lapsos cerrados.');

    // Empty section is refused without creating records (DOC-R03.3).
    $this->students->sectionStudents['1:10'] = [];
    expect(fn () => batchHandler()(new IssueSectionBatchCommand(1, 10, 1)))
        ->toThrow(BusinessRuleViolation::class, 'La sección no tiene estudiantes elegibles para emitir boletas en este período.')
        ->and($this->repo->documents)->toHaveCount(2);

    // Coordinator outside grade gets DocumentNotFound (DOC-R08.3).
    $this->permissions->hasFullScope = false;
    $this->academic->coordinated[1] = ['media_5'];
    expect(fn () => batchHandler()(new IssueSectionBatchCommand(1, 10, 1)))
        ->toThrow(DocumentNotFound::class);
});

it('removes every written PDF if persistence fails during batch issuance', function () {
    $this->repo->failOnSave = new RuntimeException('Commit failed');

    expect(fn () => batchHandler()(new IssueSectionBatchCommand(1, 10, 1)))
        ->toThrow(RuntimeException::class, 'Commit failed')
        ->and($this->storage->files)->toBe([]);
});
