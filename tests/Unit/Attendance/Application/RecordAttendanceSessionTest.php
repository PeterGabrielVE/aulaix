<?php

declare(strict_types=1);

use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionCommand;
use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionHandler;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Tests\Fixtures\Attendance\FakeAttendancePermissions;
use Tests\Fixtures\Attendance\FakeAttendanceWorld;
use Tests\Fixtures\Attendance\FixedAttendanceClock;
use Tests\Fixtures\Attendance\InlineTransactions;
use Tests\Fixtures\Attendance\InMemoryAttendanceStore;
use Tests\Fixtures\Attendance\RecordingAttendanceAudit;

test('records and updates sessions in open terms, protects closed terms with audited reasons, and enforces calendar and roster rules', function () {
    $store = new InMemoryAttendanceStore;
    $world = new FakeAttendanceWorld;
    $world->years = [
        [
            'id' => 1,
            'name' => '2026-2027',
            'status' => 'active',
            'startsOn' => '2026-09-16',
            'endsOn' => '2027-07-15',
            'terms' => [
                ['number' => 1, 'startsOn' => '2026-09-16', 'endsOn' => '2026-12-15', 'status' => 'closed'],
                ['number' => 2, 'startsOn' => '2027-01-07', 'endsOn' => '2027-03-31', 'status' => 'open'],
                ['number' => 3, 'startsOn' => '2027-04-05', 'endsOn' => '2027-07-15', 'status' => 'pending'],
            ],
        ],
        [
            'id' => 2,
            'name' => '2025-2026',
            'status' => 'closed',
            'startsOn' => '2025-09-16',
            'endsOn' => '2026-07-15',
            'terms' => [
                ['number' => 1, 'startsOn' => '2025-09-16', 'endsOn' => '2025-12-15', 'status' => 'closed'],
            ],
        ],
    ];
    $world->sectionsByYear[1] = [
        ['id' => 10, 'schoolYearId' => 1, 'gradeCode' => 'primaria_3', 'gradeName' => '3.er grado', 'level' => 'primaria', 'letter' => 'A'],
        ['id' => 20, 'schoolYearId' => 1, 'gradeCode' => 'media_1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'A'],
    ];
    $world->sectionsByYear[2] = [
        ['id' => 30, 'schoolYearId' => 2, 'gradeCode' => 'primaria_2', 'gradeName' => '2.º grado', 'level' => 'primaria', 'letter' => 'A'],
    ];
    $world->curriculum['1:media_1'] = [101];
    $world->enrollments = [
        ['studentId' => 1, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'primaria_3', 'level' => 'primaria', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
        ['studentId' => 2, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'primaria_3', 'level' => 'primaria', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
        ['studentId' => 3, 'schoolYearId' => 1, 'sectionId' => 20, 'gradeCode' => 'media_1', 'level' => 'media_general', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
    ];

    $clock = new FixedAttendanceClock(new DateTimeImmutable('2027-01-20 09:00:00'));
    $audit = new RecordingAttendanceAudit;
    $tx = new InlineTransactions;

    $teacherPerms = new FakeAttendancePermissions(accountId: 5, canRecord: true, canManage: false, isInstitutionWide: false);
    $world->teacherAssignmentsByAccount[5] = [
        'guidedSectionIds' => [10],
        'taughtAssignments' => [['sectionId' => 20, 'subjectId' => 101]],
    ];

    $teacherHandler = new RecordAttendanceSessionHandler($store, $world, $world, $world, $teacherPerms, $audit, $tx, $clock);

    // 1. Open term recording succeeds and emits 1 session-level audit event.
    $res1 = $teacherHandler(new RecordAttendanceSessionCommand(
        schoolYearId: 1,
        sectionId: 10,
        subjectId: null,
        occurredOn: '2027-01-15',
        entries: [
            ['studentId' => 1, 'status' => 'present', 'note' => null],
            ['studentId' => 2, 'status' => 'absent', 'note' => null],
        ],
    ));

    expect($res1->wasUpdated)->toBeFalse()
        ->and($res1->term)->toBe(2)
        ->and($store->count())->toBe(1)
        ->and($audit->events)->toHaveCount(1)
        ->and($audit->events[0]->type)->toBe('attendance.session.recorded');

    // 2. Re-saving in open term updates idempotently without duplicating the session.
    $res2 = $teacherHandler(new RecordAttendanceSessionCommand(
        schoolYearId: 1,
        sectionId: 10,
        subjectId: null,
        occurredOn: '2027-01-15',
        entries: [
            ['studentId' => 1, 'status' => 'present', 'note' => null],
            ['studentId' => 2, 'status' => 'justified', 'note' => 'Constancia médica'],
        ],
    ));

    expect($res2->wasUpdated)->toBeTrue()
        ->and($store->count())->toBe(1);

    // 3. Future date, gap between terms, pending term, student outside section, and closed year are rejected.
    expect(fn () => $teacherHandler(new RecordAttendanceSessionCommand(1, 10, null, '2027-01-25', [['studentId' => 1, 'status' => 'present', 'note' => null]])))
        ->toThrow(BusinessRuleViolation::class);
    expect(fn () => $teacherHandler(new RecordAttendanceSessionCommand(1, 10, null, '2026-12-25', [['studentId' => 1, 'status' => 'present', 'note' => null]])))
        ->toThrow(BusinessRuleViolation::class);
    expect(fn () => $teacherHandler(new RecordAttendanceSessionCommand(1, 10, null, '2027-01-15', [['studentId' => 3, 'status' => 'present', 'note' => null]])))
        ->toThrow(BusinessRuleViolation::class);

    // 4. Teacher cannot write in a closed term -> AuthorizationDenied (403).
    expect(fn () => $teacherHandler(new RecordAttendanceSessionCommand(1, 10, null, '2026-10-15', [['studentId' => 1, 'status' => 'present', 'note' => null]], 'Motivo')))
        ->toThrow(AuthorizationDenied::class);

    // 5. Coordinator in coordinated grade can correct closed term ONLY with a mandatory reason, audited.
    $coordPerms = new FakeAttendancePermissions(accountId: 7, canRecord: true, canManage: true, isInstitutionWide: false, isCoordinator: true);
    $world->coordinatedByAccount[7] = ['primaria_3'];
    $coordHandler = new RecordAttendanceSessionHandler($store, $world, $world, $world, $coordPerms, $audit, $tx, $clock);

    expect(fn () => $coordHandler(new RecordAttendanceSessionCommand(1, 10, null, '2026-10-15', [['studentId' => 1, 'status' => 'present', 'note' => null]], '')))
        ->toThrow(BusinessRuleViolation::class);

    $closedRes = $coordHandler(new RecordAttendanceSessionCommand(
        1, 10, null, '2026-10-15', [['studentId' => 1, 'status' => 'late', 'note' => 'Ajuste']], 'Faltaba cargar jornada del 15/10',
    ));
    expect($closedRes->wasClosedTermCorrection)->toBeTrue()
        ->and(end($audit->events)->type)->toBe('attendance.session.corrected');

    // Coordinator outside coordinated grade denied.
    expect(fn () => $coordHandler(new RecordAttendanceSessionCommand(1, 20, 101, '2026-10-15', [['studentId' => 3, 'status' => 'present', 'note' => null]], 'Ajuste')))
        ->toThrow(AuthorizationDenied::class);

    // 6. Closed school year rejects all writes even for Administrator.
    $adminPerms = new FakeAttendancePermissions(accountId: 1, canRecord: true, canManage: true, isInstitutionWide: true);
    $adminHandler = new RecordAttendanceSessionHandler($store, $world, $world, $world, $adminPerms, $audit, $tx, $clock);
    expect(fn () => $adminHandler(new RecordAttendanceSessionCommand(2, 30, null, '2025-10-15', [['studentId' => 1, 'status' => 'present', 'note' => null]], 'Motivo')))
        ->toThrow(BusinessRuleViolation::class);
});
