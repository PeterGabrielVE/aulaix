<?php

use AulaX\Documents\Application\Port\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-020 POR-R04.4, POR-R07.1 – R07.5, POR-NF01: security verification covering
 * IDOR across students and documents, voided/expired document rejection with
 * homogeneous 404 (zero oracle), medical data & third-party contact omission,
 * download rate limiting (30/min) and inactive institution denial.
 */
test('blocks IDOR, voided or expired documents, medical data leaks, download abuse and inactive institutions', function () {
    Storage::fake(config('tenancy.files_disk'));

    $institution = tenant([
        'subdomain' => 'por-sec',
        'name' => 'Colegio Seguridad Portal',
        'education_levels' => ['primaria'],
    ]);
    $director = userWithRole($institution, 'Director');
    $guardianA = userWithRole($institution, 'Representante', ['email' => 'rep.a@correo.ve']);
    $guardianB = userWithRole($institution, 'Representante', ['email' => 'rep.b@correo.ve']);
    $teacher = userWithRole($institution, 'Docente', ['email' => 'doc.sec@correo.ve']);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);
    $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_3', 'letter' => 'A', 'capacity' => 30]);

    $gAId = DB::table('guardians')->insertGetId([
        'given_names' => 'Ana', 'family_names' => 'Segura', 'document_type' => 'national_id',
        'document' => 'V11111111', 'phone' => '04141111111', 'email' => 'rep.a@correo.ve', 'account_id' => $guardianA->id,
    ]);
    $gSecondId = DB::table('guardians')->insertGetId([
        'given_names' => 'Carlos', 'family_names' => 'Privado', 'document_type' => 'national_id',
        'document' => 'V99999888', 'phone' => '04269998877', 'email' => 'secreto.padre@correo.ve', 'account_id' => null,
    ]);
    $gBId = DB::table('guardians')->insertGetId([
        'given_names' => 'Berta', 'family_names' => 'Otra', 'document_type' => 'national_id',
        'document' => 'V22222222', 'phone' => '04142222222', 'email' => 'rep.b@correo.ve', 'account_id' => $guardianB->id,
    ]);

    $studentA = DB::table('students')->insertGetId([
        'given_names' => 'Laura', 'family_names' => 'Segura', 'sex' => 'female', 'birth_date' => '2018-03-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V33000001',
        'allergies' => 'ALERGIA_SECRETA_PENICILINA', 'medical_conditions' => 'ASMA_CONFIDENCIAL', 'disability' => 'DISCAPACIDAD_SECRETA',
        'status' => 'active',
    ]);
    $studentB = DB::table('students')->insertGetId([
        'given_names' => 'Pedro', 'family_names' => 'Ajeno', 'sex' => 'male', 'birth_date' => '2018-05-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V33000002', 'status' => 'active',
    ]);

    DB::table('guardianships')->insert([
        ['student_id' => $studentA, 'guardian_id' => $gAId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true],
        ['student_id' => $studentA, 'guardian_id' => $gSecondId, 'relationship' => 'father', 'is_legal' => false, 'is_primary' => false],
        ['student_id' => $studentB, 'guardian_id' => $gBId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true],
    ]);

    DB::table('enrollments')->insert([
        ['student_id' => $studentA, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_3', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
        ['student_id' => $studentB, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_3', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
    ]);

    $pdfPath = app(DocumentStorage::class)->store('%PDF-1.4 test');
    $validDocA = DB::table('issued_documents')->insertGetId([
        'student_id' => $studentA, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_3',
        'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'sec-doc-valid-a'), 'code_hint' => 'AAAA-0001',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 test'), 'pdf_bytes' => 13,
        'student_full_name_snapshot' => 'Laura Segura', 'student_initials' => 'LS', 'student_id_last4' => '0001',
        'institution_name_snapshot' => 'Colegio Seguridad Portal', 'period_label' => 'Lapso 1 (2026-2027)',
        'issued_by' => $director->id, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => null,
    ]);
    $voidedDocA = DB::table('issued_documents')->insertGetId([
        'student_id' => $studentA, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_3',
        'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'sec-doc-void-a'), 'code_hint' => 'BBBB-0002',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 test'), 'pdf_bytes' => 13,
        'student_full_name_snapshot' => 'Laura Segura', 'student_initials' => 'LS', 'student_id_last4' => '0001',
        'institution_name_snapshot' => 'Colegio Seguridad Portal', 'period_label' => 'Lapso 1 (anulado)',
        'issued_by' => $director->id, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => now(), 'voided_by' => $director->id, 'void_reason' => 'Documento corregido',
    ]);
    $expiredDocA = DB::table('issued_documents')->insertGetId([
        'student_id' => $studentA, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_3',
        'kind' => 'study_certificate', 'term' => null, 'verification_code_hash' => hash('sha256', 'sec-doc-exp-a'), 'code_hint' => 'CCCC-0003',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 test'), 'pdf_bytes' => 13,
        'student_full_name_snapshot' => 'Laura Segura', 'student_initials' => 'LS', 'student_id_last4' => '0001',
        'institution_name_snapshot' => 'Colegio Seguridad Portal', 'period_label' => '2026-2027',
        'issued_by' => $director->id, 'issued_at' => now()->subDays(90), 'expires_at' => now()->subDay(), 'voided_at' => null,
    ]);
    $validDocB = DB::table('issued_documents')->insertGetId([
        'student_id' => $studentB, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_3',
        'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'sec-doc-valid-b'), 'code_hint' => 'DDDD-0004',
        'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 test'), 'pdf_bytes' => 13,
        'student_full_name_snapshot' => 'Pedro Ajeno', 'student_initials' => 'PA', 'student_id_last4' => '0002',
        'institution_name_snapshot' => 'Colegio Seguridad Portal', 'period_label' => 'Lapso 1 (2026-2027)',
        'issued_by' => $director->id, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => null,
    ]);

    // 1. Privacy: studentA portal payload NEVER leaks health data nor third-party guardian document/phone/email (POR-R07.3).
    $showA = $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentA}"))->assertOk();
    $payload = $showA->getContent();
    expect($payload)->not->toContain('ALERGIA_SECRETA_PENICILINA')
        ->not->toContain('ASMA_CONFIDENCIAL')
        ->not->toContain('DISCAPACIDAD_SECRETA')
        ->not->toContain('V99999888')
        ->not->toContain('04269998877')
        ->not->toContain('secreto.padre@correo.ve')
        ->not->toContain('BBBB-0002')
        ->not->toContain('CCCC-0003')
        ->not->toContain('Pedro Ajeno');

    // 2. IDOR: guardianA cannot access studentB or download studentB's document (homogeneous 404, zero oracle) (POR-R07.2, R04.4).
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentB}"))->assertNotFound();
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentB}/documentos/{$validDocB}/descargar"))->assertNotFound();
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/{$validDocB}/descargar"))->assertNotFound();

    // 3. Voided, expired and nonexistent documents all fail homogeneously with 404 (POR-R04.4).
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/{$voidedDocA}/descargar"))->assertNotFound();
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/{$expiredDocA}/descargar"))->assertNotFound();
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/999999/descargar"))->assertNotFound();

    // 4. Non-guardian staff without guardian link receives 403 on portal and download (POR-R07.1, R07.2).
    $this->actingAs($teacher)->get(tenantUrl($institution, '/mis-representados'))->assertForbidden();
    $this->actingAs($teacher)->get(tenantUrl($institution, "/mis-representados/{$studentA}"))->assertForbidden();
    $this->actingAs($teacher)->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/{$validDocA}/descargar"))->assertForbidden();

    // 5. Rate limiting on portal-downloads blocks the 31st request within a minute with 429 (POR-R07.5).
    // Five download attempts by guardianA above already consumed 5 of the 30/min budget.
    for ($i = 0; $i < 25; $i++) {
        $this->actingAs($guardianA)
            ->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/{$validDocA}/descargar"))
            ->assertOk();
    }
    $this->actingAs($guardianA)
        ->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/{$validDocA}/descargar"))
        ->assertTooManyRequests();

    // 6. Inactive institution returns 404 across portal and download routes (POR-R07.5, TEN-R03.3).
    DB::table('institutions')->where('id', $institution->id)->update(['status' => 'inactive']);
    $this->actingAs($guardianA)->get(tenantUrl($institution, '/mis-representados'))->assertNotFound();
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentA}"))->assertNotFound();
    $this->actingAs($guardianA)->get(tenantUrl($institution, "/mis-representados/{$studentA}/documentos/{$validDocA}/descargar"))->assertNotFound();
});
