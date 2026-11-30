<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-012 DOC-R04.1 – R04.6, R05.3, R05.5, R06.1 – R06.3: issuing all five
 * certificates over HTTP, missing institution assets notice, re-downloading
 * and voiding.
 */
test('issues all five certificates, handles missing assets notice, re-downloads and voids over HTTP', function () {
    Storage::fake(config('tenancy.files_disk'));

    // Institution without DEA code nor Director signature -> allowed with missing notices (DOC-R05.3).
    $institution = tenant(['subdomain' => 'doc-http-constancias', 'name' => 'Colegio Constancias', 'dea_code' => null]);
    $admin = userWithRole($institution, 'Administrador');

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_5', 'letter' => 'A', 'capacity' => 30]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Lucía', 'family_names' => 'Mendoza', 'sex' => 'female', 'birth_date' => '2010-05-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V29555444', 'status' => 'active',
    ]);
    $enrollmentId = DB::table('enrollments')->insertGetId([
        'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId,
        'grade' => 'media_5', 'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now(),
        'outcome' => 'promoted', 'outcome_recorded_at' => now(), 'outcome_recorded_by' => $admin->id,
    ]);

    // Index shows missing DEA + Director signature notices (DOC-R05.3).
    $this->actingAs($admin)
        ->get(tenantUrl($institution, '/documentos'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Documents/Index')
            ->has('missingNotices', 2)
        );

    // 1) Study, 2) Enrollment, 3) Good conduct with observation, 4) Progression/graduation.
    foreach ([
        ['kind' => 'study_certificate'],
        ['kind' => 'enrollment_certificate', 'school_year_id' => $yearId, 'validity_days' => 60],
        ['kind' => 'good_conduct_certificate', 'observation' => 'A solicitud de parte interesada.'],
        ['kind' => 'progression_certificate', 'school_year_id' => $yearId, 'graduation_only' => true],
    ] as $payload) {
        $resp = $this->actingAs($admin)
            ->post(tenantUrl($institution, "/estudiantes/{$studentId}/documentos/constancia"), $payload)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        expect($resp->getContent())->toStartWith('%PDF-');
    }

    // 5) Withdrawal certificate rejected before withdrawal, succeeds after withdrawal.
    $this->actingAs($admin)
        ->post(tenantUrl($institution, "/estudiantes/{$studentId}/documentos/constancia"), ['kind' => 'withdrawal_certificate'])
        ->assertSessionHasErrors('student');

    DB::table('student_withdrawals')->insert([
        'student_id' => $studentId, 'withdrawn_on' => '2026-11-20', 'reason' => 'moved', 'note' => 'Mudanza',
    ]);
    DB::table('students')->where('id', $studentId)->update(['status' => 'withdrawn']);
    DB::table('enrollments')->where('id', $enrollmentId)->update(['ends_on' => '2026-11-20', 'end_reason' => 'withdrawal']);

    $this->actingAs($admin)
        ->post(tenantUrl($institution, "/estudiantes/{$studentId}/documentos/constancia"), ['kind' => 'withdrawal_certificate'])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // Void one document -> re-download refused with validation error, history reflects voided.
    $docId = DB::table('issued_documents')->first()->id;
    $this->actingAs($admin)
        ->post(tenantUrl($institution, "/documentos/{$docId}/anular"), ['reason' => 'Dato corregido en la ficha'])
        ->assertRedirect();

    $this->actingAs($admin)
        ->get(tenantUrl($institution, "/documentos/{$docId}/descargar"))
        ->assertSessionHasErrors('document');

    expect(DB::table('issued_documents')->where('id', $docId)->value('voided_at'))->not->toBeNull()
        ->and(DB::table('audit_entries')->where('event_type', 'documents.document.voided')->exists())->toBeTrue();
});
