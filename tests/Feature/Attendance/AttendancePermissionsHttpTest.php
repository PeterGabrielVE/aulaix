<?php

use Carbon\Carbon;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-R04.1, R08.1 – R08.6, R09.4: HTTP permission matrix across
 * roles, Coordinator grade scoping, Teacher section/subject scoping, Media
 * homeroom guide read-only view, menu visibility and inactive institution block.
 */
test('enforces role and scope permissions across routes, menu visibility and inactive institutions', function () {
    Carbon::setTestNow('2027-01-20 09:00:00');
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'asi-perms-http',
        'name' => 'Colegio Permisos',
        'education_levels' => ['primaria', 'media_general'],
    ]);

    $director = userWithRole($institution, 'Director');
    $coordinator = userWithRole($institution, 'Coordinador');
    $teacher = userWithRole($institution, 'Docente');
    $guardian = userWithRole($institution, 'Representante');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
    ]);

    $primarySection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_1',
        'letter' => 'A',
        'capacity' => 30,
        'guide_account_id' => $teacher->id,
    ]);
    $mediaSection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 35,
        'guide_account_id' => $teacher->id,
    ]);

    $subjects = DB::table('subjects')->where('education_level', 'media_general')->limit(2)->pluck('id')->all();
    [$taughtSubject, $otherSubject] = [(int) $subjects[0], (int) $subjects[1]];

    DB::table('curriculum_subjects')->insert([
        ['school_year_id' => $yearId, 'grade' => 'media_1', 'subject_id' => $taughtSubject],
        ['school_year_id' => $yearId, 'grade' => 'media_1', 'subject_id' => $otherSubject],
    ]);
    DB::table('teaching_assignments')->insert([
        'section_id' => $mediaSection,
        'subject_id' => $taughtSubject,
        'account_id' => $teacher->id,
    ]);
    // Coordinator coordinates only media_1 (NOT primaria_1).
    DB::table('coordinator_assignments')->insert([
        'school_year_id' => $yearId,
        'account_id' => $coordinator->id,
        'level' => 'media_general',
        'grade' => 'media_1',
    ]);

    $studentPrimary = DB::table('students')->insertGetId([
        'given_names' => 'Ana', 'family_names' => 'Primaria', 'sex' => 'female', 'birth_date' => '2019-01-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V36000001', 'status' => 'active',
    ]);
    $studentMedia = DB::table('students')->insertGetId([
        'given_names' => 'Luis', 'family_names' => 'Media', 'sex' => 'male', 'birth_date' => '2014-01-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V36000002', 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        ['student_id' => $studentPrimary, 'school_year_id' => $yearId, 'section_id' => $primarySection, 'grade' => 'primaria_1', 'starts_on' => '2026-09-16', 'registered_at' => '2026-09-16 08:00:00', 'registered_by' => $director->id],
        ['student_id' => $studentMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade' => 'media_1', 'starts_on' => '2026-09-16', 'registered_at' => '2026-09-16 08:00:00', 'registered_by' => $director->id],
    ]);

    // 1. Representante gets 403 on all attendance routes and never sees 'attendance' in menu.
    $this->actingAs($guardian)
        ->get(tenantUrl($institution, '/asistencia'))
        ->assertForbidden();

    // 2. Teacher sees 'attendance' menu entry, can record guided Primaria & taught Media subject,
    //    can view other Media subject read-only (homeroom guide), CANNOT write other subject or closed term or justify.
    $this->actingAs($teacher)
        ->get(tenantUrl($institution, '/asistencia'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('layout.navigation', fn ($groups) => collect($groups)->flatMap(fn ($g) => $g['entries'])->pluck('key')->contains('attendance'))
        );

    $this->actingAs($teacher)
        ->post(tenantUrl($institution, '/asistencia/pase-lista'), [
            'school_year_id' => $yearId,
            'section_id' => $mediaSection,
            'subject_id' => $taughtSubject,
            'occurred_on' => '2027-01-15',
            'entries' => [['student_id' => $studentMedia, 'status' => 'absent', 'note' => null]],
        ])->assertRedirect();

    $this->actingAs($teacher)
        ->get(tenantUrl($institution, "/asistencia/pase-lista?school_year_id={$yearId}&section_id={$mediaSection}&subject_id={$otherSubject}&occurred_on=2027-01-15"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('sheet.canEdit', false));

    $this->actingAs($teacher)
        ->post(tenantUrl($institution, '/asistencia/pase-lista'), [
            'school_year_id' => $yearId,
            'section_id' => $mediaSection,
            'subject_id' => $otherSubject,
            'occurred_on' => '2027-01-15',
            'entries' => [['student_id' => $studentMedia, 'status' => 'present', 'note' => null]],
        ])->assertForbidden();

    $this->actingAs($teacher)
        ->post(tenantUrl($institution, '/asistencia/pase-lista'), [
            'school_year_id' => $yearId,
            'section_id' => $primarySection,
            'occurred_on' => '2026-10-15',
            'correction_reason' => 'Intento docente',
            'entries' => [['student_id' => $studentPrimary, 'status' => 'present', 'note' => null]],
        ])->assertForbidden();

    $recordId = (int) DB::table('attendance_records')->where('student_id', $studentMedia)->value('id');
    $this->actingAs($teacher)
        ->post(tenantUrl($institution, "/asistencia/asientos/{$recordId}/justificar"), ['reason' => 'No autorizado'])
        ->assertForbidden();

    // 3. Coordinator can justify & record in media_1, denied in primaria_1 (403).
    $this->actingAs($coordinator)
        ->post(tenantUrl($institution, "/asistencia/asientos/{$recordId}/justificar"), ['reason' => 'Justificado por coordinación'])
        ->assertRedirect();

    $this->actingAs($coordinator)
        ->post(tenantUrl($institution, '/asistencia/pase-lista'), [
            'school_year_id' => $yearId,
            'section_id' => $primarySection,
            'occurred_on' => '2027-01-15',
            'entries' => [['student_id' => $studentPrimary, 'status' => 'present', 'note' => null]],
        ])->assertForbidden();

    // 4. Inactive institution blocks attendance mutations (RSP-R08 / ASI-R09.4).
    DB::table('institutions')->where('id', $institution->id)->update(['status' => 'inactive']);
    $this->actingAs($director)
        ->post(tenantUrl($institution, '/asistencia/pase-lista'), [
            'school_year_id' => $yearId,
            'section_id' => $primarySection,
            'occurred_on' => '2027-01-15',
            'entries' => [['student_id' => $studentPrimary, 'status' => 'present', 'note' => null]],
        ])->assertNotFound();

    Carbon::setTestNow();
});
