<?php

declare(strict_types=1);

use AulaX\Attendance\Application\Summary\ListAttendanceAlertsQuery;
use AulaX\Attendance\Application\Summary\ShowStudentAttendanceQuery;
use AulaX\Attendance\Application\Summary\StudentAttendanceSummaryQuery;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceStatus;
use Tests\Fixtures\Attendance\FakeAttendancePermissions;
use Tests\Fixtures\Attendance\FakeAttendanceWorld;
use Tests\Fixtures\Attendance\FixedAttendanceClock;
use Tests\Fixtures\Attendance\InMemoryAttendanceStore;

test('builds risk alerts ordered by percentage, student history for active and closed years, and public summary DTOs', function () {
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
                ['number' => 1, 'startsOn' => '2026-09-16', 'endsOn' => '2026-12-15', 'status' => 'open'],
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
        ['id' => 20, 'schoolYearId' => 1, 'gradeCode' => 'media_1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'A'],
    ];
    $world->sectionsByYear[2] = [
        ['id' => 19, 'schoolYearId' => 2, 'gradeCode' => 'primaria_6', 'gradeName' => '6.º grado', 'level' => 'primaria', 'letter' => 'A'],
    ];
    $world->curriculum['1:media_1'] = [101, 102];
    $world->subjects = [101 => 'Matemática', 102 => 'Castellano'];
    $world->students = [
        1 => ['id' => 1, 'fullName' => 'Castro, Elena', 'identification' => 'V31000001'],
        2 => ['id' => 2, 'fullName' => 'Díaz, Mateo', 'identification' => 'V31000002'],
        3 => ['id' => 3, 'fullName' => 'Silva, Valeria', 'identification' => 'V31000003'],
    ];
    $world->enrollments = [
        ['studentId' => 1, 'schoolYearId' => 1, 'sectionId' => 20, 'gradeCode' => 'media_1', 'level' => 'media_general', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
        ['studentId' => 2, 'schoolYearId' => 1, 'sectionId' => 20, 'gradeCode' => 'media_1', 'level' => 'media_general', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
        ['studentId' => 3, 'schoolYearId' => 1, 'sectionId' => 20, 'gradeCode' => 'media_1', 'level' => 'media_general', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
        ['studentId' => 1, 'schoolYearId' => 2, 'sectionId' => 19, 'gradeCode' => 'primaria_6', 'level' => 'primaria', 'startsOn' => '2025-09-16', 'endsOn' => '2026-07-15', 'isCurrent' => false],
    ];

    $clock = new FixedAttendanceClock(new DateTimeImmutable('2026-10-20 09:00:00'));

    // Student 1: 100% in Castellano (2/2) but 50% in Matemática (1/2) -> overall 75.0%, at risk via Matemática!
    // Student 2: 25% overall (1/4) -> lowest, sorted first!
    // Student 3: 0 sessions -> null percentage, sorted last, not at risk.
    $dates = ['2026-10-01', '2026-10-02'];
    foreach ($dates as $i => $d) {
        $store->save(AttendanceSession::record(
            1, 1, 20, AttendanceMode::BySubject, 101, new DateTimeImmutable($d),
            [
                ['studentId' => 1, 'status' => $i === 0 ? AttendanceStatus::Present : AttendanceStatus::Absent, 'note' => null],
                ['studentId' => 2, 'status' => AttendanceStatus::Absent, 'note' => null],
            ],
            1, $clock->now(),
        ));
        $store->save(AttendanceSession::record(
            1, 1, 20, AttendanceMode::BySubject, 102, new DateTimeImmutable($d),
            [
                ['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null],
                ['studentId' => 2, 'status' => $i === 0 ? AttendanceStatus::Present : AttendanceStatus::Absent, 'note' => null],
            ],
            1, $clock->now(),
        ));
    }

    // Closed year record for student 1.
    $store->save(AttendanceSession::record(
        2, 1, 19, AttendanceMode::Daily, null, new DateTimeImmutable('2025-10-10'),
        [['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null]],
        1, $clock->now(),
    ));

    $admin = new FakeAttendancePermissions(accountId: 1, canRecord: true, canManage: true, isInstitutionWide: true);

    $alertsQuery = new ListAttendanceAlertsQuery($store, $world, $world, $world, $world, $world, $admin, $clock);
    $board = $alertsQuery(schoolYearId: 1);

    expect($board->totalStudents)->toBe(3)
        ->and($board->atRiskCount)->toBe(2)
        ->and(array_map(fn ($r) => [$r->studentId, $r->effectivePercentage, $r->atRisk], $board->rows))->toBe([
            [2, 25.0, true],
            [1, 75.0, true],
            [3, null, false],
        ])
        ->and($board->rows[1]->atRiskSubjects)->toHaveCount(1)
        ->and($board->rows[1]->atRiskSubjects[0]->subjectName)->toBe('Matemática');

    // Closed year history is read-only (canJustify = false).
    $historyQuery = new ShowStudentAttendanceQuery($store, $world, $world, $world, $world, $world, $admin);
    $closedHistory = $historyQuery(studentId: 1, schoolYearId: 2);
    expect($closedHistory->schoolYearStatus)->toBe('closed')
        ->and($closedHistory->canJustify)->toBeFalse()
        ->and($closedHistory->annual->totalSessions)->toBe(1)
        ->and($closedHistory->records)->toHaveCount(1);

    // Public cross-module summary query returns batch DTOs cleanly.
    $publicQuery = new StudentAttendanceSummaryQuery($store);
    $summaries = $publicQuery->forStudents([1, 2, 3], 1);

    expect($summaries[1]->forTerm(1)?->effectivePercentage)->toBe(75.0)
        ->and($summaries[2]->annual->effectivePercentage)->toBe(25.0)
        ->and($summaries[2]->annual->atRisk)->toBeTrue()
        ->and($summaries[3]->hasRecords())->toBeFalse()
        ->and($summaries[3]->annual->effectivePercentage)->toBeNull();
});
