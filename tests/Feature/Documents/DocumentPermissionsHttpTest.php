<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-012 DOC-R08.1 – R08.4, NF01: enforces `emitir-documentos` (403 without
 * it), Coordinator grade scope (404 outside coordinated grades), individual
 * grant to another member and menu entry visibility.
 */
test('enforces emitir-documentos, Coordinator grade scope and menu visibility', function () {
    Storage::fake(config('tenancy.files_disk'));

    $institution = tenant(['subdomain' => 'doc-http-perm', 'name' => 'Colegio Permisos', 'education_levels' => ['media_general']]);
    $admin = userWithRole($institution, 'Administrador');
    $coordinator = userWithRole($institution, 'Coordinador');
    $teacher = userWithRole($institution, 'Docente');
    $guardian = userWithRole($institution, 'Representante');

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    $media1Section = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_1', 'letter' => 'A', 'capacity' => 30]);
    $media5Section = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_5', 'letter' => 'A', 'capacity' => 30]);

    // Coordinator coordinates only media_1.
    DB::table('coordinator_assignments')->insert([
        'school_year_id' => $yearId, 'account_id' => $coordinator->id, 'level' => 'media_general', 'grade' => 'media_1',
    ]);

    $studentIn = DB::table('students')->insertGetId([
        'given_names' => 'Pedro', 'family_names' => 'In', 'sex' => 'male', 'birth_date' => '2013-01-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31001001', 'status' => 'active',
    ]);
    $studentOut = DB::table('students')->insertGetId([
        'given_names' => 'María', 'family_names' => 'Out', 'sex' => 'female', 'birth_date' => '2009-01-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V29002002', 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        ['student_id' => $studentIn, 'school_year_id' => $yearId, 'section_id' => $media1Section, 'grade' => 'media_1', 'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now()],
        ['student_id' => $studentOut, 'school_year_id' => $yearId, 'section_id' => $media5Section, 'grade' => 'media_5', 'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now()],
    ]);

    // 1) Teacher and Guardian without emitir-documentos receive 403 and do NOT see «Documentos» in menu (DOC-R08.2, R08.4).
    $this->actingAs($teacher)->get(tenantUrl($institution, '/documentos'))->assertForbidden();
    $this->actingAs($guardian)->get(tenantUrl($institution, '/documentos'))->assertForbidden();
    $this->actingAs($teacher)
        ->post(tenantUrl($institution, "/estudiantes/{$studentIn}/documentos/constancia"), ['kind' => 'study_certificate'])
        ->assertForbidden();

    // 2) Admin sees «Documentos» in the Students menu group (DOC-R08.4).
    $this->actingAs($admin)
        ->get(tenantUrl($institution, '/documentos'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('layout.navigation', function ($groups) {
            $keys = collect($groups)->flatMap(fn ($g) => collect($g['entries'])->pluck('key'))->all();

            return in_array('documents', $keys, true);
        }));

    // 3) Coordinator can issue for media_1, gets 404 for media_5 (DOC-R08.3).
    $this->actingAs($coordinator)
        ->post(tenantUrl($institution, "/estudiantes/{$studentIn}/documentos/constancia"), ['kind' => 'study_certificate'])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($coordinator)
        ->post(tenantUrl($institution, "/estudiantes/{$studentOut}/documentos/constancia"), ['kind' => 'study_certificate'])
        ->assertNotFound();

    // Admin issues a document for media_5 -> Coordinator cannot download or void it (404) nor see it in index.
    $this->actingAs($admin)
        ->post(tenantUrl($institution, "/estudiantes/{$studentOut}/documentos/constancia"), ['kind' => 'study_certificate'])
        ->assertOk();
    $outDocId = DB::table('issued_documents')->where('student_id', $studentOut)->value('id');

    $this->actingAs($coordinator)->get(tenantUrl($institution, "/documentos/{$outDocId}/descargar"))->assertNotFound();
    $this->actingAs($coordinator)->post(tenantUrl($institution, "/documentos/{$outDocId}/anular"), ['reason' => 'Fuera de grado'])->assertNotFound();
    $this->actingAs($coordinator)
        ->get(tenantUrl($institution, '/documentos'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('documents', 1));

    // 4) Granting emitir-documentos individually to Teacher allows full issuance (DOC-R08.1).
    $teacher->givePermissionTo('emitir-documentos');
    $this->actingAs($teacher)
        ->post(tenantUrl($institution, "/estudiantes/{$studentOut}/documentos/constancia"), ['kind' => 'study_certificate'])
        ->assertOk();
});
