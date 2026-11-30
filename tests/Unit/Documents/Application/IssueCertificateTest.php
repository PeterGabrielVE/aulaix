<?php

use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\IssueCertificate\IssueCertificateCommand;
use AulaX\Documents\Application\IssueCertificate\IssueCertificateHandler;
use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Tests\Fixtures\Audit\RecordingAuditTrail;
use Tests\Fixtures\Documents\FakeAcademicFacts;
use Tests\Fixtures\Documents\FakeDocumentPermissions;
use Tests\Fixtures\Documents\FakeInstitutionFacts;
use Tests\Fixtures\Documents\FakePdfRenderer;
use Tests\Fixtures\Documents\FakeQrCodeGenerator;
use Tests\Fixtures\Documents\FakeStudentRecordFacts;
use Tests\Fixtures\Documents\InMemoryDocumentStorage;
use Tests\Fixtures\Documents\InMemoryIssuedDocumentRepository;
use Tests\Fixtures\Shared\FixedClock;
use Tests\Fixtures\Shared\InlineTransactionManager;

/**
 * SPEC-012 DOC-R04.1 – R04.6, R05, R07.1, R08.3, R09: all five certificate
 * kinds, eligibility checks, validity days, good-conduct note and graduation
 * guard for students waiting to graduate (RVP-R05.5).
 */
beforeEach(function () {
    $this->repo = new InMemoryIssuedDocumentRepository;
    $this->storage = new InMemoryDocumentStorage;
    $this->renderer = new FakePdfRenderer;
    $this->qr = new FakeQrCodeGenerator;
    $this->institution = new FakeInstitutionFacts;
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
        'enrollmentId' => 100, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'media_5', 'gradeName' => '5.º año',
        'level' => 'media_general', 'sectionLetter' => 'A', 'startsOn' => '2026-09-16', 'endsOn' => null, 'endReason' => null,
        'isCurrent' => true, 'outcome' => 'promoted_with_pending', 'outcomeLabel' => 'Promovido con materia pendiente',
        'waitsToGraduate' => true, 'graduated' => false,
    ]];
});

function certificateHandler(): IssueCertificateHandler
{
    $t = test();

    return new IssueCertificateHandler(
        $t->repo, $t->storage, $t->renderer, $t->qr, $t->institution, $t->academic,
        $t->students, $t->permissions, $t->audit, $t->transactions, $t->clock,
    );
}

it('issues each certificate kind under its eligibility and expiration rules and rejects invalid requests', function () {
    // 1) Study certificate (default 90 days expiration).
    $study = certificateHandler()(new IssueCertificateCommand(5, DocumentKind::StudyCertificate));
    expect($this->repo->byId(DocumentId::fromInt($study->documentId))->expiresAt)->toEqual($this->clock->now->modify('+90 days'));

    // 2) Enrollment certificate with custom 45-day validity.
    $enroll = certificateHandler()(new IssueCertificateCommand(5, DocumentKind::EnrollmentCertificate, schoolYearId: 1, validityDays: 45));
    expect($this->repo->byId(DocumentId::fromInt($enroll->documentId))->expiresAt)->toEqual($this->clock->now->modify('+45 days'));

    // 3) Good conduct certificate with optional plain-text note (DOC-R04.4).
    $conduct = certificateHandler()(new IssueCertificateCommand(5, DocumentKind::GoodConductCertificate, goodConductNote: 'Para trámite de beca.'));
    expect($this->renderer->certificates[2]->goodConductNote)->toBe('Para trámite de beca.')
        ->and($this->repo->byId(DocumentId::fromInt($conduct->documentId))->expiresAt)->not->toBeNull();

    // 4) Withdrawal certificate rejected without withdrawal, succeeds once withdrawn (DOC-R04.3, no expiration).
    expect(fn () => certificateHandler()(new IssueCertificateCommand(5, DocumentKind::WithdrawalCertificate)))
        ->toThrow(BusinessRuleViolation::class, 'El estudiante no tiene un retiro registrado en este plantel.');

    $this->students->students[5]['latestWithdrawalDate'] = '2026-11-20';
    $this->students->students[5]['latestWithdrawalReason'] = 'Cambio de residencia';
    $withdrawal = certificateHandler()(new IssueCertificateCommand(5, DocumentKind::WithdrawalCertificate));
    expect($this->repo->byId(DocumentId::fromInt($withdrawal->documentId))->expiresAt)->toBeNull();

    // 5) Progression/graduation certificate blocks graduation when waiting to graduate (DOC-R04.5, RVP-R05.5).
    expect(fn () => certificateHandler()(new IssueCertificateCommand(5, DocumentKind::ProgressionCertificate, schoolYearId: 1, graduationOnly: true)))
        ->toThrow(BusinessRuleViolation::class, 'El estudiante aún tiene materias pendientes por aprobar para egresar.');

    $this->students->enrollments[5][0]['waitsToGraduate'] = false;
    $this->students->enrollments[5][0]['graduated'] = true;
    $this->students->enrollments[5][0]['outcomeLabel'] = 'Egresado';
    $graduation = certificateHandler()(new IssueCertificateCommand(5, DocumentKind::ProgressionCertificate, schoolYearId: 1, graduationOnly: true));
    expect($this->repo->byId(DocumentId::fromInt($graduation->documentId))->expiresAt)->toBeNull()
        ->and($this->renderer->certificates[4]->progressionResultLabel)->toBe('Egresado');

    // 6) Invalid validity days and >300 char note are rejected (DOC-R04.6).
    expect(fn () => certificateHandler()(new IssueCertificateCommand(5, DocumentKind::StudyCertificate, validityDays: 400)))
        ->toThrow(BusinessRuleViolation::class)
        ->and(fn () => certificateHandler()(new IssueCertificateCommand(5, DocumentKind::GoodConductCertificate, goodConductNote: str_repeat('a', 301))))
        ->toThrow(BusinessRuleViolation::class);

    // 7) Coordinator outside grade gets DocumentNotFound (DOC-R08.3).
    $this->permissions->hasFullScope = false;
    $this->academic->coordinated[1] = ['media_1'];
    expect(fn () => certificateHandler()(new IssueCertificateCommand(5, DocumentKind::StudyCertificate)))
        ->toThrow(DocumentNotFound::class);
});
