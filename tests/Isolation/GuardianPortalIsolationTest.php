<?php

use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\GuardianPortal\Application\DownloadStudentDocument\DownloadStudentDocumentQuery;
use AulaX\GuardianPortal\Application\ListRepresentedStudents\ListRepresentedStudentsQuery;
use AulaX\GuardianPortal\Application\ShowStudentPortal\ShowStudentPortalQuery;
use AulaX\Shared\Domain\NotFound;
use AulaX\Tenancy\Application\TenantActivator;
use AulaX\Tenancy\Application\TenantContext;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionMapper;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-020 POR-R07.4 (ADR 0009, ADR 0011): a single global guardian account
 * linked to represented students in two distinct institutions only ever sees
 * each institution's students, grades, attendance, summons and valid PDFs under
 * committed PostgreSQL RLS — both on direct PostgreSQL and PgBouncer.
 */
test('isolates guardian portal views and document downloads across institutions under PostgreSQL and PgBouncer', function () {
    Storage::fake(config('tenancy.files_disk'));

    $north = Institution::factory()->create(['subdomain' => 'por-iso-norte', 'name' => 'Colegio Portal Norte', 'education_levels' => ['primaria']]);
    $south = Institution::factory()->create(['subdomain' => 'por-iso-sur', 'name' => 'Colegio Portal Sur', 'education_levels' => ['primaria']]);
    $northCtx = TenantContext::of(InstitutionMapper::toDomain($north));
    $southCtx = TenantContext::of(InstitutionMapper::toDomain($south));

    $guardianAccountId = DB::table('users')->insertGetId([
        'name' => 'Madre Multi-Plantel',
        'email' => 'madre-por-iso@example.com',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $directorAccountId = DB::table('users')->insertGetId([
        'name' => 'Director Multi-Plantel',
        'email' => 'dir-por-iso@example.com',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $activator = app(TenantActivator::class);
    $storage = app(DocumentStorage::class);

    $northData = $activator->within($northCtx, function () use ($guardianAccountId, $directorAccountId, $storage): array {
        $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
        DB::table('terms')->insert([
            ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
            ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
            ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
        ]);
        $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_3', 'letter' => 'A', 'capacity' => 30]);
        $guardianId = DB::table('guardians')->insertGetId([
            'given_names' => 'Elena', 'family_names' => 'Norte', 'document_type' => 'national_id',
            'document' => 'V14000001', 'phone' => '04141110001', 'account_id' => $guardianAccountId,
        ]);
        $studentId = DB::table('students')->insertGetId([
            'given_names' => 'Sofía', 'family_names' => 'Norte', 'sex' => 'female', 'birth_date' => '2018-02-01',
            'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V38000001', 'status' => 'active',
        ]);
        DB::table('guardianships')->insert(['student_id' => $studentId, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true]);
        DB::table('enrollments')->insert([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_3',
            'starts_on' => '2026-09-16', 'registered_by' => $directorAccountId, 'registered_at' => now(),
        ]);
        DB::table('student_marks')->insert([
            'school_year_id' => $yearId, 'student_id' => $studentId, 'period' => '1', 'kind' => 'literal',
            'literal' => 'A', 'description' => 'Desempeño exclusivo Norte.', 'incomplete' => false,
        ]);
        $attSessionId = DB::table('attendance_sessions')->insertGetId([
            'school_year_id' => $yearId, 'term' => 1, 'section_id' => $sectionId, 'subject_id' => null,
            'occurred_on' => '2026-10-12', 'recorded_by' => $directorAccountId, 'updated_by' => $directorAccountId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('attendance_records')->insert([
            'attendance_session_id' => $attSessionId, 'student_id' => $studentId, 'status' => 'absent',
            'note' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $pdfBytes = '%PDF-1.4 boleta norte';
        $pdfPath = $storage->store($pdfBytes);
        $docId = DB::table('issued_documents')->insertGetId([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_3',
            'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'por-iso-north-doc'), 'code_hint' => 'NORT-0001',
            'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', $pdfBytes), 'pdf_bytes' => strlen($pdfBytes),
            'student_full_name_snapshot' => 'Sofía Norte', 'student_initials' => 'SN', 'student_id_last4' => '0001',
            'institution_name_snapshot' => 'Colegio Portal Norte', 'period_label' => 'Lapso 1 Norte',
            'issued_by' => $directorAccountId, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => null,
        ]);
        DB::table('summons')->insert([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_3',
            'created_by' => $directorAccountId, 'scheduled_at' => now()->addDays(3), 'location' => 'Dirección Norte',
            'reason_category' => 'attendance', 'detail' => 'Citación exclusiva del Norte.', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('studentId', 'docId', 'pdfBytes');
    });

    $southData = $activator->within($southCtx, function () use ($guardianAccountId, $directorAccountId, $storage): array {
        $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
        DB::table('terms')->insert([
            ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
            ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
            ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
        ]);
        $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_4', 'letter' => 'B', 'capacity' => 30]);
        $guardianId = DB::table('guardians')->insertGetId([
            'given_names' => 'Elena', 'family_names' => 'Sur', 'document_type' => 'national_id',
            'document' => 'V14000001', 'phone' => '04141110001', 'account_id' => $guardianAccountId,
        ]);
        $studentId = DB::table('students')->insertGetId([
            'given_names' => 'Lucas', 'family_names' => 'Sur', 'sex' => 'male', 'birth_date' => '2017-05-01',
            'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V38000002', 'status' => 'active',
        ]);
        DB::table('guardianships')->insert(['student_id' => $studentId, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true]);
        DB::table('enrollments')->insert([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_4',
            'starts_on' => '2026-09-16', 'registered_by' => $directorAccountId, 'registered_at' => now(),
        ]);
        DB::table('student_marks')->insert([
            'school_year_id' => $yearId, 'student_id' => $studentId, 'period' => '1', 'kind' => 'literal',
            'literal' => 'B', 'description' => 'Desempeño exclusivo Sur.', 'incomplete' => false,
        ]);

        $pdfBytes = '%PDF-1.4 boleta sur';
        $pdfPath = $storage->store($pdfBytes);
        $docId = DB::table('issued_documents')->insertGetId([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_4',
            'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'por-iso-south-doc'), 'code_hint' => 'SUR0-0002',
            'pdf_path' => $pdfPath, 'pdf_sha256' => hash('sha256', $pdfBytes), 'pdf_bytes' => strlen($pdfBytes),
            'student_full_name_snapshot' => 'Lucas Sur', 'student_initials' => 'LS', 'student_id_last4' => '0002',
            'institution_name_snapshot' => 'Colegio Portal Sur', 'period_label' => 'Lapso 1 Sur',
            'issued_by' => $directorAccountId, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => null,
        ]);

        return compact('studentId', 'docId', 'pdfBytes');
    });

    /** @var ListRepresentedStudentsQuery $listQuery */
    $listQuery = app(ListRepresentedStudentsQuery::class);
    /** @var ShowStudentPortalQuery $showQuery */
    $showQuery = app(ShowStudentPortalQuery::class);
    /** @var DownloadStudentDocumentQuery $downloadQuery */
    $downloadQuery = app(DownloadStudentDocumentQuery::class);

    // 1. Inside North, the shared guardian sees ONLY North's student, data and PDF.
    $activator->within($northCtx, function () use ($listQuery, $showQuery, $downloadQuery, $guardianAccountId, $northData, $southData): void {
        $index = $listQuery($guardianAccountId);
        expect($index->students)->toHaveCount(1)
            ->and($index->students[0]->id)->toBe($northData['studentId'])
            ->and($index->students[0]->attendanceAtRisk)->toBeTrue()
            ->and($index->students[0]->pendingSummonsCount)->toBe(1)
            ->and($index->students[0]->validDocumentsCount)->toBe(1);

        $portal = $showQuery($guardianAccountId, $northData['studentId']);
        expect($portal->academics['primary']['terms'][1]['literal'])->toBe('A')
            ->and($portal->documents)->toHaveCount(1)
            ->and($portal->documents[0]['id'])->toBe($northData['docId'])
            ->and($portal->summons)->toHaveCount(1)
            ->and($downloadQuery($guardianAccountId, $northData['studentId'], $northData['docId'])->bytes)->toBe($northData['pdfBytes']);

        // Cross-tenant student & document IDs are invisible (NotFound).
        expect(fn () => $showQuery($guardianAccountId, $southData['studentId']))->toThrow(NotFound::class)
            ->and(fn () => $downloadQuery($guardianAccountId, $southData['studentId'], $southData['docId']))->toThrow(NotFound::class)
            ->and(fn () => $downloadQuery($guardianAccountId, $northData['studentId'], $southData['docId']))->toThrow(NotFound::class);
    });

    // 2. Inside South, the exact same guardian account sees ONLY South's student, data and PDF.
    $activator->within($southCtx, function () use ($listQuery, $showQuery, $downloadQuery, $guardianAccountId, $northData, $southData): void {
        $index = $listQuery($guardianAccountId);
        expect($index->students)->toHaveCount(1)
            ->and($index->students[0]->id)->toBe($southData['studentId'])
            ->and($index->students[0]->attendanceAtRisk)->toBeFalse()
            ->and($index->students[0]->pendingSummonsCount)->toBe(0)
            ->and($index->students[0]->validDocumentsCount)->toBe(1);

        $portal = $showQuery($guardianAccountId, $southData['studentId']);
        expect($portal->academics['primary']['terms'][1]['literal'])->toBe('B')
            ->and($portal->documents)->toHaveCount(1)
            ->and($portal->documents[0]['id'])->toBe($southData['docId'])
            ->and($portal->summons)->toBeEmpty()
            ->and($downloadQuery($guardianAccountId, $southData['studentId'], $southData['docId'])->bytes)->toBe($southData['pdfBytes']);

        // North's student & document are completely invisible inside South.
        expect(fn () => $showQuery($guardianAccountId, $northData['studentId']))->toThrow(NotFound::class)
            ->and(fn () => $downloadQuery($guardianAccountId, $northData['studentId'], $northData['docId']))->toThrow(NotFound::class)
            ->and(fn () => $downloadQuery($guardianAccountId, $southData['studentId'], $northData['docId']))->toThrow(NotFound::class);
    });
});
