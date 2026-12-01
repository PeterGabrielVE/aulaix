<?php

use Illuminate\Support\Facades\DB;

/**
 * SPEC-019 NOT-NF04: inbox, summons and announcements screens pass axe
 * WCAG 2.1 AA accessibility checks at desktop (1280px) and phone (360px) widths
 * without horizontal overflow.
 */
test('renders inbox, summons and announcements without axe accessibility violations at desktop and 360px', function () {
    $institution = tenant([
        'subdomain' => 'not-axe',
        'name' => 'Colegio Comunicaciones Accesibles',
        'type' => 'privada',
        'education_levels' => ['primaria'],
    ]);
    $director = userWithRole($institution, 'Director');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Lucía',
        'family_names' => 'Vargas',
        'sex' => 'female',
        'birth_date' => '2018-03-10',
        'nationality' => 'V',
        'identification_type' => 'school_id',
        'identification' => '11820004321',
        'status' => 'active',
    ]);
    DB::table('notifications')->insert([
        'recipient_account_id' => $director->id,
        'category' => 'announcement',
        'title' => 'Bienvenido al año escolar',
        'body' => 'Este es un mensaje de prueba accesible.',
        'action_url' => '/notificaciones',
        'created_at' => now(),
    ]);
    DB::table('summons')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade_code' => 'primaria_3',
        'created_by' => $director->id,
        'scheduled_at' => now()->addDays(2),
        'location' => 'Dirección',
        'reason_category' => 'academic',
        'detail' => 'Reunión informativa.',
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('announcements')->insert([
        'author_account_id' => $director->id,
        'title' => 'Circular general',
        'body' => 'Recordatorio de horarios de entrada y salida.',
        'audience_type' => 'institution',
        'target_roles' => 'both',
        'recipient_count' => 10,
        'account_recipient_count' => 8,
        'sent_at' => now(),
    ]);

    $this->actingAs($director);

    foreach (['/notificaciones', '/citaciones', '/comunicados'] as $url) {
        foreach ([1280, 360] as $width) {
            visit($url)
                ->withHost("{$institution->subdomain}.localhost")
                ->resize($width, 800)
                ->assertNoAccessibilityIssues(3)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        }
    }
});
