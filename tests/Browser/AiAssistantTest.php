<?php

use AulaX\Catalogs\Application\Subjects;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-021 AIA-NF04: the AI assistant workspace (/asistente-ia) passes axe
 * WCAG 2.1 AA accessibility checks at desktop (1280px) and phone (360px)
 * widths without horizontal overflow, across all visible assistant panels.
 */
test('renders AI assistant workspace without axe accessibility violations at desktop and 360px', function () {
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'ai-axe',
        'name' => 'Colegio Asistente Accesible',
        'type' => 'privada',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director', ['email' => 'dir.ai.axe@correo.ve']);
    useTenant($institution);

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

    $subjectId = app(Subjects::class)->ofLevel('media_general')[0]['id'];
    DB::table('curriculum_subjects')->insert([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'subject_id' => $subjectId,
    ]);
    $primarySection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 30,
    ]);

    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Mateo',
        'family_names' => 'Rivas',
        'sex' => 'male',
        'birth_date' => '2018-05-11',
        'nationality' => 'V',
        'identification_type' => 'school_id',
        'identification' => '11815009911',
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $primarySection,
        'grade' => 'primaria_3',
        'starts_on' => '2026-09-16',
        'registered_by' => $director->id,
        'registered_at' => now(),
    ]);

    $this->actingAs($director);

    foreach ([1280, 360] as $width) {
        $page = visit('/asistente-ia')
            ->withHost("{$institution->subdomain}.localhost")
            ->resize($width, 800)
            ->assertSee('Asistente IA')
            ->assertSee('Revisión humana obligatoria')
            ->assertNoAccessibilityIssues(3)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);

        if ($width === 1280) {
            foreach (['Plan de evaluación', 'Comunicados y citaciones', 'Resumen de sección'] as $tabLabel) {
                $page->click($tabLabel)
                    ->assertNoAccessibilityIssues(3)
                    ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
            }
        }
    }
});
