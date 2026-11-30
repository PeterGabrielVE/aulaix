<?php

use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\ValidityPeriod;
use AulaX\Documents\Domain\VerificationCode;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-012 DOC-NF06: Documents/Index and the public QR verification page pass
 * axe WCAG 2.1 AA checks at desktop (1280px) and phone (360px) widths with
 * no horizontal overflow.
 */
test('documents index and public QR verification pass axe accessibility checks at desktop and 360px', function () {
    $institution = tenant(['subdomain' => 'doc-axe', 'name' => 'Colegio Accesible', 'dea_code' => 'S1234D', 'type' => 'privada', 'education_levels' => ['primaria']]);
    $director = userWithRole($institution, 'Director');
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Ana', 'family_names' => 'Pérez', 'sex' => 'female', 'birth_date' => '2016-01-01',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11620001234', 'status' => 'active',
    ]);
    $code = VerificationCode::generate();
    app(IssuedDocumentRepository::class)->save(IssuedDocument::issue(
        studentId: $studentId,
        schoolYearId: null,
        sectionId: null,
        gradeCode: 'primaria_3',
        kind: DocumentKind::StudyCertificate,
        term: null,
        verificationCode: $code,
        pdfPath: "institutions/{$institution->id}/documents/".str_repeat('a', 40).'.pdf',
        pdfSha256: str_repeat('b', 64),
        pdfBytes: 2048,
        studentFullNameSnapshot: 'Ana Pérez',
        publicSummary: StudentPublicSummary::fromStudent('Ana', 'Pérez', '11620001234'),
        institutionNameSnapshot: 'Colegio Accesible',
        institutionDeaSnapshot: 'S1234D',
        periodLabel: '2026-2027',
        issuedBy: $director->id,
        issuedAt: now()->toImmutable(),
        validity: ValidityPeriod::ofDays(90),
    ));

    foreach ([1280, 360] as $width) {
        visit("/verificar/{$code->normalized}")
            ->withHost("{$institution->subdomain}.localhost")
            ->resize($width, 800)
            ->assertNoAccessibilityIssues(3)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    }

    $this->actingAs($director);

    foreach ([1280, 360] as $width) {
        visit('/documentos')
            ->withHost("{$institution->subdomain}.localhost")
            ->resize($width, 800)
            ->assertNoAccessibilityIssues(3)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    }
});
