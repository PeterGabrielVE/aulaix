<?php

use AulaX\Catalogs\Application\Subjects;
use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\GuardianPortal\Application\ShowStudentPortal\ShowStudentPortalQuery;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-020 POR-NF02: full student portal view for a Media General student with
 * 12 subjects x 3 terms (108 activities), per-subject attendance, valid
 * documents and summons must load in < 300 ms with a bounded SQL query count
 * (zero N+1 across subjects, terms or activities).
 */
test('loads full 12-subject media general student portal within 300ms and bounded SQL queries', function () {
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'por-perf',
        'name' => 'Colegio Rendimiento Portal',
        'education_levels' => ['media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    $guardianUser = userWithRole($institution, 'Representante', ['email' => 'rep.perf.portal@correo.ve']);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'open'],
    ]);

    $subjectIds = array_map(fn (array $s) => $s['id'], app(Subjects::class)->ofLevel('media_general'));
    while (count($subjectIds) < 12) {
        $n = count($subjectIds) + 1;
        $subjectIds[] = DB::table('subjects')->insertGetId([
            'education_level' => 'media_general',
            'code' => "perf_sub_{$n}",
            'name' => "Asignatura Rendimiento {$n}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    $subjectIds = array_slice($subjectIds, 0, 12);

    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId, 'grade' => 'media_3', 'letter' => 'A', 'capacity' => 35,
    ]);
    DB::table('curriculum_subjects')->insert(array_map(fn (int $subjectId) => [
        'school_year_id' => $yearId,
        'grade' => 'media_3',
        'subject_id' => $subjectId,
    ], $subjectIds));

    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Luis', 'family_names' => 'Rendimiento', 'document_type' => 'national_id',
        'document' => 'V15999000', 'phone' => '04145550000', 'email' => 'rep.perf.portal@correo.ve',
        'account_id' => $guardianUser->id,
    ]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Andrés', 'family_names' => 'Rendimiento', 'sex' => 'male', 'birth_date' => '2011-05-10',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31999000', 'status' => 'active',
    ]);
    DB::table('guardianships')->insert([
        'student_id' => $studentId, 'guardian_id' => $guardianId, 'relationship' => 'father', 'is_legal' => true, 'is_primary' => true,
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'media_3',
        'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now(),
    ]);

    // Seed 12 subjects x 3 terms x 3 activities = 108 graded activities + 36 attendance sessions.
    $nowTs = now();
    $termDates = [1 => '2026-10-15', 2 => '2027-02-10', 3 => '2027-05-12'];
    foreach ($subjectIds as $idx => $subjectId) {
        foreach ([1, 2, 3] as $term) {
            $planId = DB::table('evaluation_plans')->insertGetId([
                'school_year_id' => $yearId, 'section_id' => $sectionId, 'subject_id' => $subjectId, 'term' => $term,
            ]);
            for ($pos = 1; $pos <= 3; $pos++) {
                $weight = $pos === 3 ? 4000 : 3000;
                $actId = DB::table('evaluation_activities')->insertGetId([
                    'plan_id' => $planId,
                    'name' => "Actividad {$pos} L{$term}",
                    'date' => $termDates[$term],
                    'weight' => $weight,
                    'position' => $pos,
                ]);
                DB::table('activity_grades')->insert([
                    'activity_id' => $actId,
                    'student_id' => $studentId,
                    'score' => 1400 + (($idx + $term + $pos) % 6) * 100,
                    'not_presented' => false,
                ]);
            }

            $attSessionId = DB::table('attendance_sessions')->insertGetId([
                'school_year_id' => $yearId, 'term' => $term, 'section_id' => $sectionId, 'subject_id' => $subjectId,
                'occurred_on' => $termDates[$term], 'recorded_by' => $director->id, 'updated_by' => $director->id,
                'created_at' => $nowTs, 'updated_at' => $nowTs,
            ]);
            DB::table('attendance_records')->insert([
                'attendance_session_id' => $attSessionId, 'student_id' => $studentId,
                'status' => $term === 1 && $idx < 2 ? 'absent' : 'present',
                'note' => null, 'created_at' => $nowTs, 'updated_at' => $nowTs,
            ]);
        }
    }

    // Seed 4 valid documents and 3 summons.
    $pdfPath = app(DocumentStorage::class)->store('%PDF-1.4 perf');
    for ($d = 1; $d <= 4; $d++) {
        DB::table('issued_documents')->insert([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'media_3',
            'kind' => $d <= 2 ? 'term_report' : 'study_certificate',
            'term' => $d <= 2 ? $d : null,
            'verification_code_hash' => hash('sha256', "por-perf-doc-{$d}"),
            'code_hint' => sprintf('PERF-%04d', $d),
            'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 perf'), 'pdf_bytes' => 13,
            'student_full_name_snapshot' => 'Andrés Rendimiento', 'student_initials' => 'AR', 'student_id_last4' => '9000',
            'institution_name_snapshot' => 'Colegio Rendimiento Portal', 'period_label' => "Período {$d}",
            'issued_by' => $director->id, 'issued_at' => $nowTs,
            'expires_at' => $d <= 2 ? null : $nowTs->copy()->addDays(60),
            'voided_at' => null,
        ]);
    }
    for ($s = 1; $s <= 3; $s++) {
        DB::table('summons')->insert([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'media_3',
            'created_by' => $director->id, 'scheduled_at' => $nowTs->copy()->addDays($s), 'location' => 'Coordinación',
            'reason_category' => 'academic', 'detail' => "Citación de seguimiento #{$s}.", 'status' => 'pending',
            'created_at' => $nowTs, 'updated_at' => $nowTs,
        ]);
    }

    /** @var ShowStudentPortalQuery $showPortal */
    $showPortal = app(ShowStudentPortalQuery::class);

    // Warm up PHP autoloader before timing (matches OPcache in production).
    $showPortal($guardianUser->id, $studentId);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $start = hrtime(true);
    $view = $showPortal($guardianUser->id, $studentId);
    $elapsedMs = (hrtime(true) - $start) / 1_000_000;
    $queryLog = DB::getQueryLog();
    $queryCount = count($queryLog);
    DB::disableQueryLog();

    // 48 O(1) queries across all 8 composed modules (zero N+1 over 12 subjects x 3 terms x 108 activities).
    expect($view->academics['mediaSubjects'])->toHaveCount(12)
        ->and($view->attendance['bySubject'])->toHaveCount(12)
        ->and($view->documents)->toHaveCount(4)
        ->and($view->summons)->toHaveCount(3)
        ->and($elapsedMs)->toBeLessThan(300.0)
        ->and($queryCount)->toBeLessThan(55);
})->group('perf');
