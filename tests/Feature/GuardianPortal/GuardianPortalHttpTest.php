<?php

use AulaX\Catalogs\Application\Subjects;
use AulaX\Documents\Application\Port\DocumentStorage;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-020 POR-R01 – R06: end-to-end HTTP flows for the Guardian Portal across
 * Media General (open vs. closed terms, pending subjects), Primaria, Inicial,
 * historical year switching, retired students, attendance risk, valid PDF
 * downloads, summons and the enriched Guardian Home block.
 */
test('runs end-to-end guardian portal across all levels, school years, attendance, PDF downloads, summons and home block', function () {
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'por-http',
        'name' => 'U.E. Portal Integral',
        'education_levels' => ['inicial', 'primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    $guardianUser = userWithRole($institution, 'Representante', ['email' => 'madre.portal@correo.ve']);
    useTenant($institution);

    // Closed historical school year (2025-2026) and active school year (2026-2027).
    $closedYearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2025-09-16', 'ends_on' => '2026-07-15', 'status' => 'closed',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $closedYearId, 'number' => 1, 'starts_on' => '2025-09-16', 'ends_on' => '2025-12-15', 'status' => 'closed'],
        ['school_year_id' => $closedYearId, 'number' => 2, 'starts_on' => '2026-01-07', 'ends_on' => '2026-03-31', 'status' => 'closed'],
        ['school_year_id' => $closedYearId, 'number' => 3, 'starts_on' => '2026-04-05', 'ends_on' => '2026-07-15', 'status' => 'closed'],
    ]);

    $activeYearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $activeYearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $activeYearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
        ['school_year_id' => $activeYearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $subjects = app(Subjects::class)->ofLevel('media_general');
    $mathId = $subjects[0]['id'];
    $langId = $subjects[1]['id'];
    DB::table('curriculum_subjects')->insert([
        ['school_year_id' => $activeYearId, 'grade' => 'media_2', 'subject_id' => $mathId],
        ['school_year_id' => $activeYearId, 'grade' => 'media_2', 'subject_id' => $langId],
    ]);

    $closedPrimarySection = DB::table('sections')->insertGetId(['school_year_id' => $closedYearId, 'grade' => 'primaria_6', 'letter' => 'A', 'capacity' => 30]);
    $closedRetiredSection = DB::table('sections')->insertGetId(['school_year_id' => $closedYearId, 'grade' => 'primaria_4', 'letter' => 'B', 'capacity' => 30]);
    $mediaSection = DB::table('sections')->insertGetId(['school_year_id' => $activeYearId, 'grade' => 'media_2', 'letter' => 'A', 'capacity' => 30]);
    $initialSection = DB::table('sections')->insertGetId(['school_year_id' => $activeYearId, 'grade' => 'preescolar_2', 'letter' => 'A', 'capacity' => 25]);

    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Elena', 'family_names' => 'Vargas', 'document_type' => 'national_id',
        'document' => 'V14555001', 'phone' => '04141234567', 'email' => 'madre.portal@correo.ve',
        'account_id' => $guardianUser->id,
    ]);

    $sMedia = DB::table('students')->insertGetId([
        'given_names' => 'Camila', 'family_names' => 'Vargas', 'sex' => 'female', 'birth_date' => '2012-04-10',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V32000001', 'status' => 'active',
    ]);
    $sInitial = DB::table('students')->insertGetId([
        'given_names' => 'Lucas', 'family_names' => 'Vargas', 'sex' => 'male', 'birth_date' => '2021-08-12',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '12114555001', 'status' => 'active',
    ]);
    $sRetired = DB::table('students')->insertGetId([
        'given_names' => 'Diego', 'family_names' => 'Vargas', 'sex' => 'male', 'birth_date' => '2016-01-20',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11614555001', 'status' => 'withdrawn',
    ]);

    DB::table('guardianships')->insert([
        ['student_id' => $sMedia, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true],
        ['student_id' => $sInitial, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => false, 'is_primary' => false],
        ['student_id' => $sRetired, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true],
    ]);

    DB::table('enrollments')->insert([
        ['student_id' => $sMedia, 'school_year_id' => $closedYearId, 'section_id' => $closedPrimarySection, 'grade' => 'primaria_6', 'starts_on' => '2025-09-16', 'registered_by' => $director->id, 'registered_at' => now()->subYear()],
        ['student_id' => $sMedia, 'school_year_id' => $activeYearId, 'section_id' => $mediaSection, 'grade' => 'media_2', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
        ['student_id' => $sInitial, 'school_year_id' => $activeYearId, 'section_id' => $initialSection, 'grade' => 'preescolar_2', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
        ['student_id' => $sRetired, 'school_year_id' => $closedYearId, 'section_id' => $closedRetiredSection, 'grade' => 'primaria_4', 'starts_on' => '2025-09-16', 'registered_by' => $director->id, 'registered_at' => now()->subYear()],
    ]);

    // Grades: Media General (term 1 closed + term 2 open), Primaria in closed year, Inicial report.
    $planT1 = DB::table('evaluation_plans')->insertGetId(['school_year_id' => $activeYearId, 'section_id' => $mediaSection, 'subject_id' => $mathId, 'term' => 1]);
    $actT1 = DB::table('evaluation_activities')->insertGetId(['plan_id' => $planT1, 'name' => 'Examen Parcial', 'date' => '2026-10-15', 'weight' => 10000, 'position' => 1]);
    DB::table('activity_grades')->insert(['activity_id' => $actT1, 'student_id' => $sMedia, 'score' => 1800, 'not_presented' => false]);

    $planT2 = DB::table('evaluation_plans')->insertGetId(['school_year_id' => $activeYearId, 'section_id' => $mediaSection, 'subject_id' => $mathId, 'term' => 2]);
    $actT2 = DB::table('evaluation_activities')->insertGetId(['plan_id' => $planT2, 'name' => 'Taller Práctico', 'date' => '2027-01-20', 'weight' => 10000, 'position' => 1]);
    DB::table('activity_grades')->insert(['activity_id' => $actT2, 'student_id' => $sMedia, 'score' => 1500, 'not_presented' => false]);

    DB::table('student_marks')->insert([
        ['school_year_id' => $closedYearId, 'student_id' => $sMedia, 'period' => 'final', 'kind' => 'literal', 'literal' => 'A', 'description' => 'Desempeño sobresaliente en 6.º grado.', 'incomplete' => false],
        ['school_year_id' => $activeYearId, 'student_id' => $sInitial, 'period' => '1', 'kind' => 'report', 'literal' => null, 'description' => 'Avanza en motricidad fina y convivencia.', 'incomplete' => false],
        ['school_year_id' => $closedYearId, 'student_id' => $sRetired, 'period' => 'final', 'kind' => 'literal', 'literal' => 'B', 'description' => 'Culminó el grado satisfactoriamente.', 'incomplete' => false],
    ]);

    // Attendance: sMedia has 100 % unjustified absence -> atRisk = true.
    $attSessionId = DB::table('attendance_sessions')->insertGetId([
        'school_year_id' => $activeYearId, 'term' => 1, 'section_id' => $mediaSection, 'subject_id' => $mathId,
        'occurred_on' => '2026-10-20', 'recorded_by' => $director->id, 'updated_by' => $director->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('attendance_records')->insert([
        'attendance_session_id' => $attSessionId, 'student_id' => $sMedia, 'status' => 'absent',
        'note' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Valid PDF document for sMedia in activeYear.
    $pdfBytes = '%PDF-1.4 boleta lapso 1 camila';
    $pdfPath = app(DocumentStorage::class)->store($pdfBytes);
    $docId = DB::table('issued_documents')->insertGetId([
        'student_id' => $sMedia, 'school_year_id' => $activeYearId, 'section_id' => $mediaSection, 'grade_code' => 'media_2',
        'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'por-http-doc-1'), 'code_hint' => 'ABCD-1234',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', $pdfBytes), 'pdf_bytes' => strlen($pdfBytes),
        'student_full_name_snapshot' => 'Camila Vargas', 'student_initials' => 'CV', 'student_id_last4' => '0001',
        'institution_name_snapshot' => 'U.E. Portal Integral', 'period_label' => 'Lapso 1 (2026-2027)',
        'issued_by' => $director->id, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => null,
    ]);

    // Pending summons for sMedia.
    DB::table('summons')->insert([
        'student_id' => $sMedia, 'school_year_id' => $activeYearId, 'section_id' => $mediaSection, 'grade_code' => 'media_2',
        'created_by' => $director->id, 'scheduled_at' => now()->addDays(4), 'location' => 'Coordinación',
        'reason_category' => 'attendance', 'detail' => 'Revisión de inasistencias del lapso 1.', 'status' => 'pending',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // 1. Guardian Home (/guardian) shows enriched block with risk flag, pending summons and valid documents (POR-R06).
    $this->actingAs($guardianUser)->get(tenantUrl($institution, '/guardian'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Home/Guardian')
            ->where('home.myStudents.pendingSummons', 1)
            ->has('home.myStudents.students', 3));

    // 2. Represented list (/mis-representados) shows all 3 linked students (including non-legal and retired) with indicators (POR-R01.1, R01.4, R07.1).
    $this->actingAs($guardianUser)->get(tenantUrl($institution, '/mis-representados'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MyStudents/Index')
            ->has('students', 3)
            ->where('pendingSummonsTotal', 1)
            ->where('students', function ($students) use ($sMedia) {
                $camila = collect($students)->firstWhere('id', $sMedia);

                return $camila !== null
                    && $camila['attendanceAtRisk'] === true
                    && $camila['pendingSummonsCount'] === 1
                    && $camila['validDocumentsCount'] === 1
                    && str_contains((string) $camila['sectionLabel'], '2.º año');
            }));

    // 3. Active year portal view for Media General student (POR-R01.2, R02.1, R02.4, R03, R04.1, R05.1).
    $this->actingAs($guardianUser)->get(tenantUrl($institution, "/mis-representados/{$sMedia}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MyStudents/Show')
            ->where('selectedYearId', $activeYearId)
            ->has('enrolledYears', 2)
            ->where('academics.level', 'media_general')
            ->where('academics.canShowFinal', false)
            ->where('academics.mediaSubjects.0.terms.1.average', '18')
            ->where('academics.mediaSubjects.0.terms.1.inProgress', false)
            ->where('academics.mediaSubjects.0.terms.2.inProgress', true)
            ->where('academics.mediaSubjects.0.finalScore', null)
            ->where('attendance.atRisk', true)
            ->has('attendance.bySubject', 1)
            ->has('attendance.recentIncidents', 1)
            ->has('documents', 1)
            ->where('documents.0.id', $docId)
            ->has('summons', 1));

    // 4. Switching school_year_id to historical closed year shows Primaria final literal (POR-R01.3, R02.2).
    $this->actingAs($guardianUser)->get(tenantUrl($institution, "/mis-representados/{$sMedia}?school_year_id={$closedYearId}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MyStudents/Show')
            ->where('selectedYearId', $closedYearId)
            ->where('academics.level', 'primaria')
            ->where('academics.canShowFinal', true)
            ->where('academics.primary.final.literal', 'A'));

    // 5. Inicial student (linked with is_legal = false) shows descriptive report (POR-R02.3, R07.1).
    $this->actingAs($guardianUser)->get(tenantUrl($institution, "/mis-representados/{$sInitial}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MyStudents/Show')
            ->where('academics.level', 'inicial')
            ->where('academics.initial.1.description', 'Avanza en motricidad fina y convivencia.'));

    // 6. Retired student defaults to most recent closed year (POR-R01.4).
    $this->actingAs($guardianUser)->get(tenantUrl($institution, "/mis-representados/{$sRetired}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('MyStudents/Show')
            ->where('selectedYearId', $closedYearId)
            ->where('academics.primary.final.literal', 'B'));

    // 7. Valid PDF download delivers immutable bytes with security headers (POR-R04.2, R04.3).
    $download = $this->actingAs($guardianUser)
        ->get(tenantUrl($institution, "/mis-representados/{$sMedia}/documentos/{$docId}/descargar"));

    $download->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($download->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($download->headers->get('Content-Disposition'))->toContain('attachment;')
        ->and($download->getContent())->toBe($pdfBytes);
});
