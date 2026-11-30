<?php

declare(strict_types=1);

use AulaX\Attendance\Application\Justify\JustifyAbsenceCommand;
use AulaX\Attendance\Application\Justify\JustifyAbsenceHandler;
use AulaX\Attendance\Application\Justify\JustifyAbsenceRangeCommand;
use AulaX\Attendance\Application\Justify\JustifyAbsenceRangeHandler;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Tests\Fixtures\Attendance\FakeAttendancePermissions;
use Tests\Fixtures\Attendance\FakeAttendanceWorld;
use Tests\Fixtures\Attendance\FixedAttendanceClock;
use Tests\Fixtures\Attendance\InlineTransactions;
use Tests\Fixtures\Attendance\InMemoryAttendanceStore;
use Tests\Fixtures\Attendance\RecordingAttendanceAudit;

test('justifies individual and date-range absences within scope and audits closed-term interventions', function () {
    $store = new InMemoryAttendanceStore;
    $world = new FakeAttendanceWorld;
    $world->years = [[
        'id' => 1,
        'name' => '2026-2027',
        'status' => 'active',
        'startsOn' => '2026-09-16',
        'endsOn' => '2027-07-15',
        'terms' => [
            ['number' => 1, 'startsOn' => '2026-09-16', 'endsOn' => '2026-12-15', 'status' => 'closed'],
            ['number' => 2, 'startsOn' => '2027-01-07', 'endsOn' => '2027-03-31', 'status' => 'open'],
        ],
    ]];
    $world->sectionsByYear[1] = [
        ['id' => 10, 'schoolYearId' => 1, 'gradeCode' => 'primaria_3', 'gradeName' => '3.er grado', 'level' => 'primaria', 'letter' => 'A'],
        ['id' => 20, 'schoolYearId' => 1, 'gradeCode' => 'media_1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'A'],
    ];
    $world->students = [
        1 => ['id' => 1, 'fullName' => 'Pérez, Ana', 'identification' => 'V31000001'],
        2 => ['id' => 2, 'fullName' => 'Rojas, Pedro', 'identification' => 'V31000002'],
    ];
    $world->enrollments = [
        ['studentId' => 1, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'primaria_3', 'level' => 'primaria', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
        ['studentId' => 2, 'schoolYearId' => 1, 'sectionId' => 20, 'gradeCode' => 'media_1', 'level' => 'media_general', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
    ];

    $clock = new FixedAttendanceClock(new DateTimeImmutable('2027-01-20 11:00:00'));
    $audit = new RecordingAttendanceAudit;
    $tx = new InlineTransactions;

    // Seed 3 sessions for student 1: Dec 10 (closed term, Absent), Jan 10 (open, Present), Jan 12 (open, Absent).
    $s1 = $store->save(AttendanceSession::record(
        1, 1, 10, AttendanceMode::Daily, null, new DateTimeImmutable('2026-12-10'),
        [['studentId' => 1, 'status' => AttendanceStatus::Absent, 'note' => null]],
        5, $clock->now(),
    ));
    $s2 = $store->save(AttendanceSession::record(
        1, 2, 10, AttendanceMode::Daily, null, new DateTimeImmutable('2027-01-10'),
        [['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null]],
        5, $clock->now(),
    ));
    $s3 = $store->save(AttendanceSession::record(
        1, 2, 10, AttendanceMode::Daily, null, new DateTimeImmutable('2027-01-12'),
        [['studentId' => 1, 'status' => AttendanceStatus::Absent, 'note' => null]],
        5, $clock->now(),
    ));

    // Teacher without gestionar-asistencia denied.
    $teacherPerms = new FakeAttendancePermissions(accountId: 5, canRecord: true, canManage: false, isInstitutionWide: false);
    $teacherSingle = new JustifyAbsenceHandler($store, $world, $world, $teacherPerms, $audit, $tx, $clock);
    expect(fn () => $teacherSingle(new JustifyAbsenceCommand($s1->entryFor(1)->id->value, 'Reposo')))
        ->toThrow(AuthorizationDenied::class);

    // Coordinator of primaria_3 justifies closed-term record s1 individually.
    $coordPerms = new FakeAttendancePermissions(accountId: 7, canRecord: true, canManage: true, isInstitutionWide: false, isCoordinator: true);
    $world->coordinatedByAccount[7] = ['primaria_3'];

    $singleHandler = new JustifyAbsenceHandler($store, $world, $world, $coordPerms, $audit, $tx, $clock);
    $singleHandler(new JustifyAbsenceCommand($s1->entryFor(1)->id->value, 'Reposo pediátrico'));

    expect($store->findById($s1->id())?->entryFor(1)?->status)->toBe(AttendanceStatus::Justified)
        ->and($audit->events[0]->type)->toBe('attendance.absence.justified');

    // Justifying Present entry s2 fails.
    expect(fn () => $singleHandler(new JustifyAbsenceCommand($s2->entryFor(1)->id->value, 'Error')))
        ->toThrow(BusinessRuleViolation::class);

    // Range justification over Jan 10..Jan 15 updates only s3 (Absent), leaving s2 (Present) intact and creating no new entries.
    $rangeHandler = new JustifyAbsenceRangeHandler($store, $world, $world, $world, $world, $coordPerms, $audit, $tx, $clock);
    $result = $rangeHandler(new JustifyAbsenceRangeCommand(1, 1, '2027-01-10', '2027-01-15', 'Viaje familiar autorizado'));

    expect($result->updatedCount)->toBe(1)
        ->and($result->closedTermCount)->toBe(0)
        ->and($store->findById($s2->id())?->entryFor(1)?->status)->toBe(AttendanceStatus::Present)
        ->and($store->findById($s3->id())?->entryFor(1)?->status)->toBe(AttendanceStatus::Justified)
        ->and($store->count())->toBe(3)
        ->and($audit->events[1]->type)->toBe('attendance.absences.justified_range');

    // Coordinator cannot justify student 2 in media_1 (outside coordinated grades).
    expect(fn () => $rangeHandler(new JustifyAbsenceRangeCommand(2, 1, '2027-01-10', '2027-01-15', 'Reposo')))
        ->toThrow(AuthorizationDenied::class);
});
