<?php

use AulaX\Catalogs\Application\Subjects;
use AulaX\Documents\Application\IssueCertificate\IssueCertificateCommand;
use AulaX\Documents\Application\IssueCertificate\IssueCertificateHandler;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchCommand;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchHandler;
use AulaX\Documents\Application\VerifyDocument\VerifyDocumentQuery;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\ValidityPeriod;
use AulaX\Documents\Domain\VerificationCode;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-012 DOC-NF05: latency budgets for single document issuance (< 2 s p95),
 * public QR verification (< 200 ms p95) and 40-student section batch (< 15 s).
 */
test('meets latency budgets for single issuance, public QR verification and 40-student batch', function () {
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant(['subdomain' => 'doc-perf', 'name' => 'Colegio Rendimiento', 'dea_code' => 'S7777D']);
    $admin = userWithRole($institution, 'Administrador');
    $this->actingAs($admin);

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-01', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $subjects = array_slice(app(Subjects::class)->ofLevel('media_general'), 0, 5);
    foreach ($subjects as $subject) {
        DB::table('curriculum_subjects')->insert(['school_year_id' => $yearId, 'grade' => 'media_1', 'subject_id' => $subject['id']]);
    }
    $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_1', 'letter' => 'A', 'capacity' => 40]);

    $studentIds = [];
    for ($i = 1; $i <= 40; $i++) {
        $sid = DB::table('students')->insertGetId([
            'given_names' => "Estudiante {$i}", 'family_names' => sprintf('Apellido %02d', $i), 'sex' => $i % 2 === 0 ? 'female' : 'male',
            'birth_date' => '2013-02-01', 'nationality' => 'V', 'identification_type' => 'national_id',
            'identification' => sprintf('V3100%04d', $i), 'status' => 'active',
        ]);
        $studentIds[] = $sid;
        DB::table('enrollments')->insert([
            'student_id' => $sid, 'school_year_id' => $yearId, 'section_id' => $sectionId,
            'grade' => 'media_1', 'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now(),
        ]);
    }

    foreach ($subjects as $subject) {
        $planId = DB::table('evaluation_plans')->insertGetId(['school_year_id' => $yearId, 'section_id' => $sectionId, 'subject_id' => $subject['id'], 'term' => 1]);
        $activityId = DB::table('evaluation_activities')->insertGetId(['plan_id' => $planId, 'name' => 'Examen', 'date' => '2026-10-15', 'weight' => 10000, 'position' => 1]);
        $gradeRows = array_map(fn (int $sid) => ['activity_id' => $activityId, 'student_id' => $sid, 'score' => 1500, 'not_presented' => false], $studentIds);
        DB::table('activity_grades')->insert($gradeRows);
    }

    // Warm up dompdf font/cache once.
    app(IssueCertificateHandler::class)(new IssueCertificateCommand($studentIds[0], DocumentKind::StudyCertificate));

    // 1) Single issuance < 2000 ms (p95 over 5 runs).
    $singleMs = [];
    for ($i = 0; $i < 5; $i++) {
        $start = hrtime(true);
        app(IssueCertificateHandler::class)(new IssueCertificateCommand($studentIds[$i], DocumentKind::StudyCertificate));
        $singleMs[] = (hrtime(true) - $start) / 1e6;
    }
    sort($singleMs);

    // 2) Public QR verification < 200 ms (p95 over 10 runs).
    $code = VerificationCode::generate();
    app(IssuedDocumentRepository::class)->save(IssuedDocument::issue(
        studentId: $studentIds[0], schoolYearId: $yearId, sectionId: $sectionId, gradeCode: 'media_1',
        kind: DocumentKind::StudyCertificate, term: null, verificationCode: $code,
        pdfPath: "institutions/{$institution->id}/documents/".str_repeat('a', 40).'.pdf',
        pdfSha256: str_repeat('b', 64), pdfBytes: 1000, studentFullNameSnapshot: 'Estudiante 1 Apellido 01',
        publicSummary: StudentPublicSummary::fromStudent('Estudiante 1', 'Apellido 01', 'V31000001'),
        institutionNameSnapshot: 'Colegio Rendimiento', institutionDeaSnapshot: 'S7777D', periodLabel: '2026-2027',
        issuedBy: $admin->id, issuedAt: now()->toImmutable(), validity: ValidityPeriod::ofDays(90),
    ));

    $verifyMs = [];
    for ($i = 0; $i < 10; $i++) {
        $start = hrtime(true);
        app(VerifyDocumentQuery::class)($code->normalized);
        $verifyMs[] = (hrtime(true) - $start) / 1e6;
    }
    sort($verifyMs);

    // 3) 40-student section batch < 15000 ms.
    $batchStart = hrtime(true);
    $batch = app(IssueSectionBatchHandler::class)(new IssueSectionBatchCommand($yearId, $sectionId, 1));
    $batchMs = (hrtime(true) - $batchStart) / 1e6;

    expect($batch->documentCount)->toBe(40)
        ->and($singleMs[(int) floor(count($singleMs) * 0.95)])->toBeLessThan(2000.0)
        ->and($verifyMs[(int) floor(count($verifyMs) * 0.95)])->toBeLessThan(200.0)
        ->and($batchMs)->toBeLessThan(15000.0);
})->group('perf');
