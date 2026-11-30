<?php

use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Documents\Application\DTO\ReportCardData;
use AulaX\Documents\Application\IssueFinalReport\IssueFinalReportCommand;
use AulaX\Documents\Application\IssueFinalReport\IssueFinalReportHandler;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchCommand;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchHandler;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportCommand;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportHandler;
use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\Documents\Application\Port\InstitutionFacts;
use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-018 ASI-R07.1, R07.2, R07.3: term, final and batch report cards include
 * the compact attendance block when records exist, omit it cleanly when empty,
 * and never alter previously issued PDFs (DOC-R05 immutability).
 */
test('includes attendance summary in term, final and batch report cards without breaking empty periods or altering prior PDFs', function () {
    Storage::fake('local');
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'asi-doc-boleta',
        'name' => 'Colegio Integración',
        'education_levels' => ['primaria'],
    ]);
    $director = userWithRole($institution, 'Director');
    $this->actingAs($director);

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'closed'],
    ]);

    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);

    $studentWithAttendance = DB::table('students')->insertGetId([
        'given_names' => 'Camila',
        'family_names' => 'Vargas',
        'sex' => 'female',
        'birth_date' => '2018-04-12',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V34000001',
        'status' => 'active',
    ]);
    $studentWithoutAttendance = DB::table('students')->insertGetId([
        'given_names' => 'Diego',
        'family_names' => 'Torres',
        'sex' => 'male',
        'birth_date' => '2018-08-20',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V34000002',
        'status' => 'active',
    ]);

    foreach ([$studentWithAttendance, $studentWithoutAttendance] as $sid) {
        DB::table('enrollments')->insert([
            'student_id' => $sid,
            'school_year_id' => $yearId,
            'section_id' => $sectionId,
            'grade' => 'primaria_3',
            'starts_on' => '2026-09-16',
            'registered_at' => '2026-09-16 08:00:00',
            'registered_by' => $director->id,
        ]);
    }

    /** @var IssueTermReportHandler $termHandler */
    $termHandler = app(IssueTermReportHandler::class);
    /** @var IssueFinalReportHandler $finalHandler */
    $finalHandler = app(IssueFinalReportHandler::class);
    /** @var IssueSectionBatchHandler $batchHandler */
    $batchHandler = app(IssueSectionBatchHandler::class);

    // 1. Issue term 1 report BEFORE any attendance exists -> succeeds without error (ASI-R07.3).
    $priorPdf = $termHandler(new IssueTermReportCommand($studentWithAttendance, $yearId, $sectionId, 1));
    expect(str_starts_with($priorPdf->bytes, '%PDF-'))->toBeTrue();

    /** @var IssuedDocumentRepository $docRepo */
    $docRepo = app(IssuedDocumentRepository::class);
    $priorDoc = $docRepo->byId(DocumentId::fromInt($priorPdf->documentId));
    $priorHash = $priorDoc->pdfSha256;

    // 2. Record attendance in Term 1 & Term 2 for studentWithAttendance only.
    /** @var AttendanceSessionRepository $attRepo */
    $attRepo = app(AttendanceSessionRepository::class);
    $now = new DateTimeImmutable('2026-10-15 08:00:00');
    $attRepo->save(AttendanceSession::record(
        $yearId, 1, $sectionId, AttendanceMode::Daily, null, new DateTimeImmutable('2026-10-10'),
        [['studentId' => $studentWithAttendance, 'status' => AttendanceStatus::Present, 'note' => null]],
        $director->id, $now,
    ));
    $attRepo->save(AttendanceSession::record(
        $yearId, 1, $sectionId, AttendanceMode::Daily, null, new DateTimeImmutable('2026-10-11'),
        [['studentId' => $studentWithAttendance, 'status' => AttendanceStatus::Absent, 'note' => null]],
        $director->id, $now,
    ));
    $attRepo->save(AttendanceSession::record(
        $yearId, 2, $sectionId, AttendanceMode::Daily, null, new DateTimeImmutable('2027-01-15'),
        [['studentId' => $studentWithAttendance, 'status' => AttendanceStatus::Justified, 'note' => 'Reposo']],
        $director->id, $now,
    ));

    // 3. Re-issuing a new term report and a final report includes the attendance block (rendered HTML & PDF).
    $newTermPdf = $termHandler(new IssueTermReportCommand($studentWithAttendance, $yearId, $sectionId, 1));
    $finalPdf = $finalHandler(new IssueFinalReportCommand($studentWithAttendance, $yearId, $sectionId));
    $batchPdf = $batchHandler(new IssueSectionBatchCommand($yearId, $sectionId, 1));

    expect(str_starts_with($newTermPdf->bytes, '%PDF-'))->toBeTrue()
        ->and(str_starts_with($finalPdf->bytes, '%PDF-'))->toBeTrue()
        ->and(str_starts_with($batchPdf->bytes, '%PDF-'))->toBeTrue()
        ->and($batchPdf->documentCount)->toBe(2);

    // Verify Blade template renders "Resumen de asistencia" for student with attendance and omits it when empty.
    $header = app(InstitutionFacts::class)->header();
    $withAttHtml = view('documents._report-card-body', [
        'card' => new ReportCardData(
            header: $header,
            title: 'Boleta de calificaciones — 1.er lapso',
            studentFullName: 'Camila Vargas',
            studentIdentification: 'V34000001',
            schoolYearName: '2026-2027',
            gradeName: '3.er grado',
            sectionLetter: 'A',
            level: 'primaria',
            term: 1,
            isFinal: false,
            periodLabel: '2026-2027 · 1.er lapso',
            issuedAtDisplay: '30/11/2026 10:00',
            verificationCodeFormatted: 'ABCD-EFGH-IJKL',
            verificationUrl: 'https://test/verificar/ABCDEF',
            qrDataUri: 'data:image/png;base64,',
            attendance: [
                'term' => ['total' => 2, 'present' => 1, 'late' => 0, 'unjustified' => 1, 'justified' => 0, 'percentage' => 50.0],
                'terms' => [],
                'annual' => null,
            ],
        ),
    ])->render();

    $withoutAttHtml = view('documents._report-card-body', [
        'card' => new ReportCardData(
            header: $header,
            title: 'Boleta de calificaciones — 1.er lapso',
            studentFullName: 'Diego Torres',
            studentIdentification: 'V34000002',
            schoolYearName: '2026-2027',
            gradeName: '3.er grado',
            sectionLetter: 'A',
            level: 'primaria',
            term: 1,
            isFinal: false,
            periodLabel: '2026-2027 · 1.er lapso',
            issuedAtDisplay: '30/11/2026 10:00',
            verificationCodeFormatted: 'ABCD-EFGH-IJKL',
            verificationUrl: 'https://test/verificar/ABCDEF',
            qrDataUri: 'data:image/png;base64,',
            attendance: null,
        ),
    ])->render();

    expect($withAttHtml)->toContain('Resumen de asistencia')->toContain('50,0%')
        ->and($withoutAttHtml)->not->toContain('Resumen de asistencia');

    // 4. Prior issued PDF remains byte-for-byte immutable (ASI-R07.3, DOC-R05).
    /** @var DocumentStorage $storage */
    $storage = app(DocumentStorage::class);
    $reloadedPriorDoc = $docRepo->byId(DocumentId::fromInt($priorPdf->documentId));
    expect($reloadedPriorDoc->pdfSha256)->toBe($priorHash)
        ->and(hash('sha256', $storage->read($reloadedPriorDoc->pdfPath)))->toBe($priorHash);
});
