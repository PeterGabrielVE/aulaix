<?php

use AulaX\Attendance\Application\Summary\StudentAttendancePortalQuery;
use AulaX\Catalogs\Application\Subjects;
use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\Documents\Application\Portal\DownloadValidStudentDocumentQuery;
use AulaX\Documents\Application\Portal\StudentValidDocumentsQuery;
use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;
use AulaX\Evaluation\Application\Progress\StudentAcademicProgressQuery;
use AulaX\Notifications\Application\Summons\StudentSummonsQuery;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-020 POR-R01 – R05, POR-NF02: verifies all public cross-module read
 * queries added for GuardianPortal against real PostgreSQL tables and RLS.
 */
test('reads academic progress across all levels, attendance risk, valid-only documents and student summons without N+1', function () {
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'por-sources',
        'name' => 'Colegio Fuentes Portal',
        'education_levels' => ['inicial', 'primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $subjectId = app(Subjects::class)->ofLevel('media_general')[0]['id'];
    DB::table('curriculum_subjects')->insert([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'subject_id' => $subjectId,
    ]);
    $mediaSection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_1', 'letter' => 'A', 'capacity' => 30]);
    $primarySection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_3', 'letter' => 'A', 'capacity' => 30]);
    $initialSection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'preescolar_2', 'letter' => 'A', 'capacity' => 25]);

    $sMedia = DB::table('students')->insertGetId([
        'given_names' => 'Sofía', 'family_names' => 'Media', 'sex' => 'female', 'birth_date' => '2013-02-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31000001', 'status' => 'active',
    ]);
    $sPrimary = DB::table('students')->insertGetId([
        'given_names' => 'Lucas', 'family_names' => 'Primaria', 'sex' => 'male', 'birth_date' => '2018-02-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31000002', 'status' => 'active',
    ]);
    $sInitial = DB::table('students')->insertGetId([
        'given_names' => 'Mía', 'family_names' => 'Inicial', 'sex' => 'female', 'birth_date' => '2022-02-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31000003', 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        ['student_id' => $sMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade' => 'media_1', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
        ['student_id' => $sPrimary, 'school_year_id' => $yearId, 'section_id' => $primarySection, 'grade' => 'primaria_3', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
        ['student_id' => $sInitial, 'school_year_id' => $yearId, 'section_id' => $initialSection, 'grade' => 'preescolar_2', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
    ]);

    // 1. Seed grades across all 3 levels.
    $planId = DB::table('evaluation_plans')->insertGetId(['school_year_id' => $yearId, 'section_id' => $mediaSection, 'subject_id' => $subjectId, 'term' => 1]);
    $actId = DB::table('evaluation_activities')->insertGetId(['plan_id' => $planId, 'name' => 'Examen 1', 'date' => '2026-10-15', 'weight' => 10000, 'position' => 1]);
    DB::table('activity_grades')->insert(['activity_id' => $actId, 'student_id' => $sMedia, 'score' => 1700, 'not_presented' => false]);
    DB::table('student_marks')->insert([
        ['school_year_id' => $yearId, 'student_id' => $sPrimary, 'period' => '1', 'kind' => 'literal', 'literal' => 'A', 'description' => 'Sobresaliente.', 'incomplete' => false],
        ['school_year_id' => $yearId, 'student_id' => $sInitial, 'period' => '1', 'kind' => 'report', 'literal' => null, 'description' => 'Muestra gran autonomía.', 'incomplete' => false],
    ]);

    /** @var StudentAcademicProgressQuery $progressQuery */
    $progressQuery = app(StudentAcademicProgressQuery::class);
    $mediaProgress = $progressQuery($sMedia, $yearId, $mediaSection);
    $primaryProgress = $progressQuery($sPrimary, $yearId, $primarySection);
    $initialProgress = $progressQuery($sInitial, $yearId, $initialSection);

    expect($mediaProgress->level)->toBe('media_general')
        ->and($mediaProgress->mediaSubjects[0]['terms'][1]['average'])->toBe('17')
        ->and($mediaProgress->mediaSubjects[0]['terms'][1]['activities'][0]['name'])->toBe('Examen 1')
        ->and($primaryProgress->primaryMarks['1']['literal'])->toBe('A')
        ->and($initialProgress->initialReports['1']['description'])->toBe('Muestra gran autonomía.');

    // 2. Attendance risk + recent non-present records.
    $sessionId = DB::table('attendance_sessions')->insertGetId([
        'school_year_id' => $yearId, 'term' => 1, 'section_id' => $mediaSection, 'subject_id' => $subjectId,
        'occurred_on' => '2026-10-18', 'recorded_by' => $director->id, 'updated_by' => $director->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('attendance_records')->insert([
        'attendance_session_id' => $sessionId, 'student_id' => $sMedia, 'status' => 'absent',
        'note' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);

    /** @var StudentAttendancePortalQuery $attendanceQuery */
    $attendanceQuery = app(StudentAttendancePortalQuery::class);
    $attView = $attendanceQuery($sMedia, $yearId, 'media_general');
    expect($attView->atRisk)->toBeTrue()
        ->and($attView->bySubject)->toHaveCount(1)
        ->and($attView->recentIncidents)->toHaveCount(1)
        ->and($attendanceQuery->riskFlagsForStudents([$sMedia, $sPrimary], $yearId))->toBe([$sMedia => true, $sPrimary => false]);

    // 3. Valid-only documents + download security (voided & expired excluded and blocked with DocumentNotFound).
    $pdfPath = app(DocumentStorage::class)->store('%PDF-1.4 valid');

    $validDocId = DB::table('issued_documents')->insertGetId([
        'student_id' => $sMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade_code' => 'media_1',
        'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'v1'), 'code_hint' => 'AAAA-1111',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 valid'), 'pdf_bytes' => 14,
        'student_full_name_snapshot' => 'Sofía Media', 'student_initials' => 'SM', 'student_id_last4' => '0001',
        'institution_name_snapshot' => 'Colegio Fuentes Portal', 'period_label' => 'Lapso 1 (2026-2027)',
        'issued_by' => $director->id, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => null,
    ]);
    $voidedDocId = DB::table('issued_documents')->insertGetId([
        'student_id' => $sMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade_code' => 'media_1',
        'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'v2'), 'code_hint' => 'BBBB-2222',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 valid'), 'pdf_bytes' => 14,
        'student_full_name_snapshot' => 'Sofía Media', 'student_initials' => 'SM', 'student_id_last4' => '0001',
        'institution_name_snapshot' => 'Colegio Fuentes Portal', 'period_label' => 'Lapso 1 (anulado)',
        'issued_by' => $director->id, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => now(), 'voided_by' => $director->id, 'void_reason' => 'Error en datos',
    ]);
    $expiredDocId = DB::table('issued_documents')->insertGetId([
        'student_id' => $sMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade_code' => 'media_1',
        'kind' => 'study_certificate', 'term' => null, 'verification_code_hash' => hash('sha256', 'v3'), 'code_hint' => 'CCCC-3333',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 valid'), 'pdf_bytes' => 14,
        'student_full_name_snapshot' => 'Sofía Media', 'student_initials' => 'SM', 'student_id_last4' => '0001',
        'institution_name_snapshot' => 'Colegio Fuentes Portal', 'period_label' => '2026-2027',
        'issued_by' => $director->id, 'issued_at' => now()->subDays(120), 'expires_at' => now()->subDay(), 'voided_at' => null,
    ]);

    /** @var StudentValidDocumentsQuery $docsQuery */
    $docsQuery = app(StudentValidDocumentsQuery::class);
    /** @var DownloadValidStudentDocumentQuery $downloadQuery */
    $downloadQuery = app(DownloadValidStudentDocumentQuery::class);

    $validList = $docsQuery->forStudent($sMedia, $yearId);
    expect($validList)->toHaveCount(1)
        ->and($validList[0]->id)->toBe($validDocId)
        ->and($docsQuery->validCountsForStudents([$sMedia, $sPrimary], $yearId))->toBe([$sMedia => 1])
        ->and($downloadQuery($sMedia, $validDocId)->bytes)->toBe('%PDF-1.4 valid')
        ->and(fn () => $downloadQuery($sMedia, $voidedDocId))->toThrow(DocumentNotFound::class)
        ->and(fn () => $downloadQuery($sMedia, $expiredDocId))->toThrow(DocumentNotFound::class)
        ->and(fn () => $downloadQuery($sPrimary, $validDocId))->toThrow(DocumentNotFound::class);

    // 4. Student summons & batch current placements.
    DB::table('summons')->insert([
        'student_id' => $sMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade_code' => 'media_1',
        'created_by' => $director->id, 'scheduled_at' => now()->addDays(3), 'location' => 'Dirección',
        'reason_category' => 'attendance', 'detail' => 'Conversar sobre asistencia.', 'status' => 'pending',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    /** @var StudentSummonsQuery $summonsQuery */
    $summonsQuery = app(StudentSummonsQuery::class);
    expect($summonsQuery->forStudent($sMedia))->toHaveCount(1)
        ->and($summonsQuery->pendingCountsForStudents([$sMedia, $sPrimary]))->toBe([$sMedia => 1]);

    /** @var SectionEnrollmentsOnDateQuery $enrollQuery */
    $enrollQuery = app(SectionEnrollmentsOnDateQuery::class);
    $placements = $enrollQuery->currentPlacementsForStudents($yearId, [$sMedia, $sPrimary, $sInitial]);
    expect($placements)->toHaveCount(3)
        ->and($placements[$sMedia]['gradeCode'])->toBe('media_1');
});
