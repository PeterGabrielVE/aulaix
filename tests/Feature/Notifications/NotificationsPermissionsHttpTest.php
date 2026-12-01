<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * SPEC-019 NOT-R04.3, R05.2, R06.2, R07.1, R07.2, R07.6, NOT-NF01:
 * permission matrix, role/grade/section scoping, announcement rate limit
 * (10/min), menu entries and inactive institution blocking.
 */
test('enforces permissions, role scope, rate limits, menu entries and inactive institution blocks', function () {
    Carbon::setTestNow('2026-11-10 08:00:00');
    Queue::fake();

    $institution = tenant([
        'subdomain' => 'not-perms-http',
        'name' => 'Colegio Permisos',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    $coordinator = userWithRole($institution, 'Coordinador');
    $teacher = userWithRole($institution, 'Docente');
    $guardianUser = userWithRole($institution, 'Representante');
    $studentUser = userWithRole($institution, 'Estudiante');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    $primarySection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
        'guide_account_id' => $teacher->id,
    ]);
    $mediaSection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    DB::table('coordinator_assignments')->insert([
        'school_year_id' => $yearId,
        'account_id' => $coordinator->id,
        'level' => 'primaria',
        'grade' => 'primaria_3',
    ]);

    $mediaStudentId = DB::table('students')->insertGetId([
        'given_names' => 'Andrés',
        'family_names' => 'Pérez',
        'sex' => 'male',
        'birth_date' => '2013-02-01',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V36000201',
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $mediaStudentId,
        'school_year_id' => $yearId,
        'section_id' => $mediaSection,
        'grade' => 'media_1',
        'starts_on' => '2026-09-16',
        'registered_by' => $director->id,
        'registered_at' => now(),
    ]);
    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Carmen',
        'family_names' => 'Pérez',
        'document_type' => 'national_id',
        'document' => 'V16000201',
        'phone' => '04145556677',
        'email' => $guardianUser->email,
        'account_id' => $guardianUser->id,
    ]);
    DB::table('guardianships')->insert([
        'student_id' => $mediaStudentId,
        'guardian_id' => $guardianId,
        'relationship' => 'mother',
        'is_legal' => true,
        'is_primary' => true,
    ]);

    // 1. Permission matrix for /comunicados and /citaciones (NOT-R07.1, R07.2).
    $this->actingAs($teacher)->get(tenantUrl($institution, '/comunicados'))->assertForbidden();
    $this->actingAs($guardianUser)->get(tenantUrl($institution, '/comunicados'))->assertForbidden();
    $this->actingAs($studentUser)->get(tenantUrl($institution, '/comunicados'))->assertForbidden();
    $this->actingAs($studentUser)->get(tenantUrl($institution, '/citaciones'))->assertForbidden();
    $this->actingAs($guardianUser)->post(tenantUrl($institution, '/citaciones'), [
        'student_id' => $mediaStudentId,
        'scheduled_at' => '2026-11-15T10:00',
        'location' => 'Dirección',
        'reason_category' => 'academic',
        'detail' => 'No permitido.',
    ])->assertForbidden();

    // 2. Teacher cannot summon student outside their sections; Coordinator cannot send institution-wide or out-of-grade announcements (NOT-R04.3, R06.2).
    $this->actingAs($teacher)->post(tenantUrl($institution, '/citaciones'), [
        'student_id' => $mediaStudentId,
        'scheduled_at' => '2026-11-15T10:00',
        'location' => 'Aula',
        'reason_category' => 'academic',
        'detail' => 'Sección ajena.',
    ])->assertForbidden();

    $this->actingAs($coordinator)->post(tenantUrl($institution, '/comunicados'), [
        'title' => 'Todo el plantel',
        'body' => 'No permitido para Coordinador.',
        'audience_type' => 'institution',
        'target_roles' => 'both',
    ])->assertForbidden();

    $this->actingAs($coordinator)->post(tenantUrl($institution, '/comunicados'), [
        'title' => 'Grado ajeno',
        'body' => 'Media no está coordinado.',
        'audience_type' => 'grade',
        'audience_grade' => 'media_1',
        'target_roles' => 'guardians',
    ])->assertForbidden();

    // 3. Rate limit announcements-send: 10/min allowed, 11th returns 429 (NOT-NF01).
    for ($i = 1; $i <= 10; $i++) {
        $this->actingAs($director)->post(tenantUrl($institution, '/comunicados'), [
            'title' => "Aviso #{$i}",
            'body' => 'Contenido del aviso.',
            'audience_type' => 'section',
            'audience_section_id' => $primarySection,
            'target_roles' => 'teachers',
        ])->assertRedirect();
    }
    $this->actingAs($director)->post(tenantUrl($institution, '/comunicados'), [
        'title' => 'Aviso #11 bloqueado',
        'body' => 'Debe activar rate limit.',
        'audience_type' => 'section',
        'audience_section_id' => $primarySection,
        'target_roles' => 'teachers',
    ])->assertStatus(429);

    // 4. Every active member can view /notificaciones (including Student).
    $this->actingAs($studentUser)->get(tenantUrl($institution, '/notificaciones'))->assertOk();

    // 5. Inactive institution blocks all notification/summons/announcement routes (NOT-R07.6).
    DB::table('institutions')->where('id', $institution->id)->update(['status' => 'inactive']);
    $this->actingAs($director)->get(tenantUrl($institution, '/notificaciones'))->assertNotFound();
    $this->actingAs($director)->get(tenantUrl($institution, '/citaciones'))->assertNotFound();
    $this->actingAs($director)->get(tenantUrl($institution, '/comunicados'))->assertNotFound();
});
