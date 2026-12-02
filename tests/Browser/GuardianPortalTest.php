<?php

use AulaX\Catalogs\Application\Subjects;
use AulaX\Documents\Application\Port\DocumentStorage;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-020 POR-NF04: Guardian Home (/guardian), represented list
 * (/mis-representados) and full student portal (/mis-representados/{student})
 * pass axe WCAG 2.1 AA accessibility checks at desktop (1280px) and phone
 * (360px) widths without horizontal overflow.
 */
test('renders guardian home, represented list and student portal without axe accessibility violations at desktop and 360px', function () {
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'por-axe',
        'name' => 'Colegio Portal Accesible',
        'type' => 'privada',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    $guardianUser = userWithRole($institution, 'Representante', ['email' => 'rep.axe@correo.ve']);
    useTenant($institution);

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
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 30,
    ]);

    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Carmen',
        'family_names' => 'Salazar',
        'document_type' => 'national_id',
        'document' => 'V14111222',
        'phone' => '04141112233',
        'email' => 'rep.axe@correo.ve',
        'account_id' => $guardianUser->id,
    ]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Valeria',
        'family_names' => 'Salazar',
        'sex' => 'female',
        'birth_date' => '2013-06-14',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V34000111',
        'status' => 'active',
    ]);
    DB::table('guardianships')->insert([
        'student_id' => $studentId,
        'guardian_id' => $guardianId,
        'relationship' => 'mother',
        'is_legal' => true,
        'is_primary' => true,
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade' => 'media_1',
        'starts_on' => '2026-09-16',
        'registered_by' => $director->id,
        'registered_at' => now(),
    ]);

    $planId = DB::table('evaluation_plans')->insertGetId([
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'subject_id' => $subjectId,
        'term' => 1,
    ]);
    $activityId = DB::table('evaluation_activities')->insertGetId([
        'plan_id' => $planId,
        'name' => 'Evaluación 1',
        'date' => '2026-10-12',
        'weight' => 10000,
        'position' => 1,
    ]);
    DB::table('activity_grades')->insert([
        'activity_id' => $activityId,
        'student_id' => $studentId,
        'score' => 1700,
        'not_presented' => false,
    ]);

    $attSessionId = DB::table('attendance_sessions')->insertGetId([
        'school_year_id' => $yearId,
        'term' => 1,
        'section_id' => $sectionId,
        'subject_id' => $subjectId,
        'occurred_on' => '2026-10-15',
        'recorded_by' => $director->id,
        'updated_by' => $director->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('attendance_records')->insert([
        'attendance_session_id' => $attSessionId,
        'student_id' => $studentId,
        'status' => 'absent',
        'note' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $pdfPath = app(DocumentStorage::class)->store('%PDF-1.4 accesible');
    DB::table('issued_documents')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade_code' => 'media_1',
        'kind' => 'term_report',
        'term' => 1,
        'verification_code_hash' => hash('sha256', 'axe-doc-1'),
        'code_hint' => 'AXE1-0001',
        'pdf_path' => $pdfPath,
        'pdf_sha256' => hash('sha256', '%PDF-1.4 accesible'),
        'pdf_bytes' => 18,
        'student_full_name_snapshot' => 'Valeria Salazar',
        'student_initials' => 'VS',
        'student_id_last4' => '0111',
        'institution_name_snapshot' => 'Colegio Portal Accesible',
        'period_label' => 'Lapso 1 (2026-2027)',
        'issued_by' => $director->id,
        'issued_at' => now(),
        'expires_at' => null,
        'voided_at' => null,
    ]);

    DB::table('summons')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade_code' => 'media_1',
        'created_by' => $director->id,
        'scheduled_at' => now()->addDays(3),
        'location' => 'Dirección',
        'reason_category' => 'attendance',
        'detail' => 'Seguimiento de asistencia del primer lapso.',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($guardianUser);

    foreach (['/guardian', '/mis-representados', "/mis-representados/{$studentId}"] as $url) {
        foreach ([1280, 360] as $width) {
            visit($url)
                ->withHost("{$institution->subdomain}.localhost")
                ->resize($width, 800)
                ->assertNoAccessibilityIssues(3)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        }
    }
});
