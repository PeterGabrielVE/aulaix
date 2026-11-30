<?php

use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Tenancy\Application\TenantActivator;
use AulaX\Tenancy\Application\TenantContext;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionMapper;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-R09.2, R09.3 (ADR 0016): real two-institution isolation against
 * committed PostgreSQL rows (runs under both direct Postgres and PgBouncer
 * `--group=rls`).
 */
test('isolates attendance sessions and records across institutions under PostgreSQL and PgBouncer', function () {
    $north = Institution::factory()->create(['subdomain' => 'asi-iso-norte', 'name' => 'Colegio Norte']);
    $south = Institution::factory()->create(['subdomain' => 'asi-iso-sur', 'name' => 'Colegio Sur']);
    $northCtx = TenantContext::of(InstitutionMapper::toDomain($north));
    $southCtx = TenantContext::of(InstitutionMapper::toDomain($south));

    $actorId = DB::table('users')->insertGetId([
        'name' => 'Admin Iso',
        'email' => 'admin-asi-iso@example.com',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $activator = app(TenantActivator::class);
    $repo = app(AttendanceSessionRepository::class);
    $summaryDir = app(AttendanceSummaryDirectory::class);

    $seeded = $activator->within($northCtx, function () use ($repo, $actorId): array {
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
            'given_names' => 'Ana',
            'family_names' => 'Norte',
            'sex' => 'female',
            'birth_date' => '2018-01-01',
            'nationality' => 'V',
            'identification_type' => 'national_id',
            'identification' => 'V37000111',
            'status' => 'active',
        ]);

        $saved = $repo->save(AttendanceSession::record(
            schoolYearId: $yearId,
            term: 1,
            sectionId: $sectionId,
            mode: AttendanceMode::Daily,
            subjectId: null,
            occurredOn: new DateTimeImmutable('2026-10-15'),
            rawEntries: [['studentId' => $studentId, 'status' => AttendanceStatus::Absent, 'note' => null]],
            actorId: $actorId,
            now: new DateTimeImmutable('2026-10-15 08:00:00'),
        ));

        return [
            'yearId' => $yearId,
            'sectionId' => $sectionId,
            'studentId' => $studentId,
            'sessionId' => $saved->id(),
            'recordId' => $saved->entryFor($studentId)->id,
        ];
    });

    // North reads its own committed session & summary cleanly.
    $northCheck = $activator->within($northCtx, fn () => [
        'session' => $repo->findById($seeded['sessionId']),
        'summary' => $summaryDir->summariesByTermForStudents($seeded['yearId'], [$seeded['studentId']]),
    ]);
    expect($northCheck['session'])->not->toBeNull()
        ->and($northCheck['summary'][$seeded['studentId']][1]->unjustifiedAbsences)->toBe(1);

    // South sees NOTHING via repository, summary directory or direct SQL (RLS enforces S-01).
    $southCheck = $activator->within($southCtx, fn () => [
        'byId' => $repo->findById($seeded['sessionId']),
        'byKey' => $repo->findByKey($seeded['sectionId'], null, new DateTimeImmutable('2026-10-15')),
        'byRecord' => $repo->findByRecordId($seeded['recordId']),
        'summary' => $summaryDir->summariesByTermForStudents($seeded['yearId'], [$seeded['studentId']]),
        'rawSessions' => DB::table('attendance_sessions')->count(),
        'rawRecords' => DB::table('attendance_records')->count(),
    ]);

    expect($southCheck['byId'])->toBeNull()
        ->and($southCheck['byKey'])->toBeNull()
        ->and($southCheck['byRecord'])->toBeNull()
        ->and($southCheck['summary'])->toBe([])
        ->and($southCheck['rawSessions'])->toBe(0)
        ->and($southCheck['rawRecords'])->toBe(0);
});
