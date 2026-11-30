<?php

use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Attendance\Domain\DateRange;
use AulaX\Attendance\Domain\JustificationReason;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-R01.1, R01.2, R02.5, R09.2, ADR 0016: repository round-trip,
 * partial unique indexes (subject_id NULL vs NOT NULL), CHECK constraints and RLS.
 */
test('persists sessions, enforces partial uniqueness and check constraints, and isolates by RLS', function () {
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $north = tenant(['subdomain' => 'asi-repo-norte', 'name' => 'Colegio Norte']);
    $actor = userWithRole($north, 'Administrador');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    $primarySectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    $mediaSectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 35,
    ]);
    $subjectId = (int) DB::table('subjects')->where('education_level', 'media_general')->value('id');

    $studentA = DB::table('students')->insertGetId([
        'given_names' => 'Ana',
        'family_names' => 'Pérez',
        'sex' => 'female',
        'birth_date' => '2017-05-10',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V31000001',
        'status' => 'active',
    ]);
    $studentB = DB::table('students')->insertGetId([
        'given_names' => 'Luis',
        'family_names' => 'Gómez',
        'sex' => 'male',
        'birth_date' => '2017-06-12',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V31000002',
        'status' => 'active',
    ]);

    /** @var AttendanceSessionRepository $repo */
    $repo = app(AttendanceSessionRepository::class);
    $date = new DateTimeImmutable('2026-10-15');
    $now = new DateTimeImmutable('2026-10-15 08:30:00');

    // Save daily session (subject_id NULL) and verify round-trip.
    $daily = AttendanceSession::record(
        schoolYearId: $yearId,
        term: 1,
        sectionId: $primarySectionId,
        mode: AttendanceMode::Daily,
        subjectId: null,
        occurredOn: $date,
        rawEntries: [
            ['studentId' => $studentA, 'status' => AttendanceStatus::Present, 'note' => null],
            ['studentId' => $studentB, 'status' => AttendanceStatus::Absent, 'note' => null],
        ],
        actorId: $actor->id,
        now: $now,
    );
    $savedDaily = $repo->save($daily);

    expect($savedDaily->id())->not->toBeNull()
        ->and($savedDaily->entries())->toHaveCount(2);

    // Partial unique index prevents duplicate daily session (subject_id IS NULL).
    expect(fn () => DB::transaction(fn () => DB::table('attendance_sessions')->insert([
        'school_year_id' => $yearId,
        'term' => 1,
        'section_id' => $primarySectionId,
        'subject_id' => null,
        'occurred_on' => '2026-10-15',
        'recorded_by' => $actor->id,
        'updated_by' => $actor->id,
    ])))->toThrow(QueryException::class);

    // Save Media General session (subject_id NOT NULL).
    $media = AttendanceSession::record(
        schoolYearId: $yearId,
        term: 1,
        sectionId: $mediaSectionId,
        mode: AttendanceMode::BySubject,
        subjectId: $subjectId,
        occurredOn: $date,
        rawEntries: [
            ['studentId' => $studentA, 'status' => AttendanceStatus::Late, 'note' => 'Llegó 10 min tarde'],
        ],
        actorId: $actor->id,
        now: $now,
    );
    $savedMedia = $repo->save($media);

    // Partial unique index prevents duplicate subject session (subject_id IS NOT NULL).
    expect(fn () => DB::transaction(fn () => DB::table('attendance_sessions')->insert([
        'school_year_id' => $yearId,
        'term' => 1,
        'section_id' => $mediaSectionId,
        'subject_id' => $subjectId,
        'occurred_on' => '2026-10-15',
        'recorded_by' => $actor->id,
        'updated_by' => $actor->id,
    ])))->toThrow(QueryException::class);

    // CHECK constraint rejects justified record without a non-empty note.
    expect(fn () => DB::transaction(fn () => DB::table('attendance_records')->insert([
        'attendance_session_id' => $savedMedia->id()->value,
        'student_id' => $studentB,
        'status' => 'justified',
        'note' => '   ',
    ])))->toThrow(QueryException::class);

    // Update existing session idempotently without duplicating rows.
    $loaded = $repo->findByKey($primarySectionId, null, $date, forUpdate: true);
    $loaded->justifyStudent($studentB, JustificationReason::of('Reposo médico'), $actor->id, $now->modify('+1 hour'));
    $updated = $repo->save($loaded);

    expect(DB::table('attendance_sessions')->where('section_id', $primarySectionId)->count())->toBe(1)
        ->and(DB::table('attendance_records')->where('attendance_session_id', $savedDaily->id()->value)->count())->toBe(2)
        ->and($updated->entryFor($studentB)?->status)->toBe(AttendanceStatus::Justified)
        ->and($updated->entryFor($studentB)?->note->value)->toBe('Reposo médico');

    // Lookup by record ID and by student date range work as expected.
    $recordId = $updated->entryFor($studentB)->id;
    $foundByRecord = $repo->findByRecordId($recordId);
    expect($foundByRecord)->not->toBeNull()
        ->and($foundByRecord['studentId'])->toBe($studentB);

    $inRange = $repo->findForStudentInRange(
        $yearId,
        $studentA,
        DateRange::of(new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-10-31')),
    );
    expect($inRange)->toHaveCount(2);

    // Another institution sees none of these rows via PostgreSQL RLS.
    tenant(['subdomain' => 'asi-repo-sur', 'name' => 'Colegio Sur']);
    expect($repo->findById($savedDaily->id()))->toBeNull()
        ->and($repo->findByKey($primarySectionId, null, $date))->toBeNull()
        ->and($repo->findByRecordId($recordId))->toBeNull();
});
