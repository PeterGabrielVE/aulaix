<?php

use AulaX\Catalogs\Application\Subjects;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-012 DOC-R01 – R03, R05.4, R09, NF04: HTTP issuance of term, final and
 * section-batch report cards, response security headers and immutability after
 * later grade changes.
 */
test('issues term, final and batch report cards over HTTP with immutability after grade edits', function () {
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant(['subdomain' => 'doc-http-boletas', 'name' => 'Colegio Boletas', 'dea_code' => 'S4321D']);
    $admin = userWithRole($institution, 'Administrador');

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    foreach ([1 => 'closed', 2 => 'open', 3 => 'pending'] as $num => $status) {
        DB::table('terms')->insert([
            'school_year_id' => $yearId, 'number' => $num,
            'starts_on' => $num === 1 ? '2026-09-16' : ($num === 2 ? '2027-01-07' : '2027-04-01'),
            'ends_on' => $num === 1 ? '2026-12-15' : ($num === 2 ? '2027-03-31' : '2027-07-15'),
            'status' => $status,
        ]);
    }

    $subjectId = app(Subjects::class)->ofLevel('media_general')[0]['id'];
    DB::table('curriculum_subjects')->insert(['school_year_id' => $yearId, 'grade' => 'media_1', 'subject_id' => $subjectId]);
    $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_1', 'letter' => 'A', 'capacity' => 30]);

    $studentA = DB::table('students')->insertGetId([
        'given_names' => 'Ana', 'family_names' => 'Zapata', 'sex' => 'female', 'birth_date' => '2013-02-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31111111', 'status' => 'active',
    ]);
    $studentB = DB::table('students')->insertGetId([
        'given_names' => 'Carlos', 'family_names' => 'Alvarado', 'sex' => 'male', 'birth_date' => '2013-05-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31222222', 'status' => 'active',
    ]);
    foreach ([$studentA, $studentB] as $sid) {
        DB::table('enrollments')->insert([
            'student_id' => $sid, 'school_year_id' => $yearId, 'section_id' => $sectionId,
            'grade' => 'media_1', 'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now(),
        ]);
    }

    $planId = DB::table('evaluation_plans')->insertGetId(['school_year_id' => $yearId, 'section_id' => $sectionId, 'subject_id' => $subjectId, 'term' => 1]);
    $activityId = DB::table('evaluation_activities')->insertGetId(['plan_id' => $planId, 'name' => 'Examen 1', 'date' => '2026-10-15', 'weight' => 10000, 'position' => 1]);
    DB::table('activity_grades')->insert([
        ['activity_id' => $activityId, 'student_id' => $studentA, 'score' => 1500, 'not_presented' => false],
        ['activity_id' => $activityId, 'student_id' => $studentB, 'score' => 1800, 'not_presented' => false],
    ]);

    // 1) Open term rejected; closed term 1 returns valid PDF with security headers.
    $this->actingAs($admin)
        ->post(tenantUrl($institution, "/estudiantes/{$studentA}/documentos/boleta-lapso"), [
            'school_year_id' => $yearId, 'section_id' => $sectionId, 'term' => 2,
        ])
        ->assertSessionHasErrors('term');

    $pdfResponse = $this->actingAs($admin)
        ->post(tenantUrl($institution, "/estudiantes/{$studentA}/documentos/boleta-lapso"), [
            'school_year_id' => $yearId, 'section_id' => $sectionId, 'term' => 1,
        ])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $originalBytes = $pdfResponse->getContent();
    expect($originalBytes)->toStartWith('%PDF-');

    $docId = DB::table('issued_documents')->where('student_id', $studentA)->value('id');

    // 2) Mutating grade afterwards does NOT alter the stored PDF returned on re-download (DOC-R05.4, R05.5).
    DB::table('activity_grades')->where('student_id', $studentA)->update(['score' => 2000]);
    $redownload = $this->actingAs($admin)
        ->get(tenantUrl($institution, "/documentos/{$docId}/descargar"))
        ->assertOk()
        ->getContent();
    expect($redownload)->toBe($originalBytes);

    // 3) Batch issuance registers one individual record per eligible student + audits batch (DOC-R03.1, R03.2).
    $batchResponse = $this->actingAs($admin)
        ->post(tenantUrl($institution, "/secciones/{$sectionId}/documentos/boletas"), [
            'school_year_id' => $yearId, 'term' => 1,
        ])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($batchResponse->getContent())->toStartWith('%PDF-')
        ->and(DB::table('issued_documents')->count())->toBe(3)
        ->and(DB::table('audit_entries')->where('event_type', 'documents.batch.issued')->exists())->toBeTrue();

    // 4) Closing term 3 allows final report issuance (DOC-R02).
    DB::table('terms')->where('school_year_id', $yearId)->where('number', 3)->update(['status' => 'closed']);
    $this->actingAs($admin)
        ->post(tenantUrl($institution, "/estudiantes/{$studentA}/documentos/boleta-final"), [
            'school_year_id' => $yearId, 'section_id' => $sectionId,
        ])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});
