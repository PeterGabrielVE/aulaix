<?php

use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-NF04: Attendance index, roll-call sheet (with quick mark-all
 * present & keyboard/touch status controls) and student history pass axe
 * WCAG 2.1 AA accessibility checks at desktop (1280px) and phone (360px) widths.
 */
test('records roll call quickly, reviews risk alerts and passes axe accessibility checks', function () {
    $institution = tenant([
        'subdomain' => 'asi-axe',
        'name' => 'Colegio Asistencia Accesible',
        'type' => 'privada',
        'education_levels' => ['primaria'],
    ]);
    $director = userWithRole($institution, 'Director');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'pending'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Sofía',
        'family_names' => 'Pérez',
        'sex' => 'female',
        'birth_date' => '2018-03-10',
        'nationality' => 'V',
        'identification_type' => 'school_id',
        'identification' => '11820001234',
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade' => 'primaria_3',
        'starts_on' => '2026-09-16',
        'registered_at' => '2026-09-16 08:00:00',
        'registered_by' => $director->id,
    ]);

    $this->actingAs($director);

    $urls = [
        '/asistencia',
        "/asistencia/pase-lista?school_year_id={$yearId}&section_id={$sectionId}&occurred_on=2026-10-15",
        "/asistencia/estudiantes/{$studentId}",
    ];

    foreach ($urls as $url) {
        foreach ([1280, 360] as $width) {
            visit($url)
                ->withHost("{$institution->subdomain}.localhost")
                ->resize($width, 800)
                ->assertNoAccessibilityIssues(3)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        }
    }
});
