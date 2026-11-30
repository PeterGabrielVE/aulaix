<?php

declare(strict_types=1);

use AulaX\Attendance\Application\Sheet\LoadAttendanceSheetQuery;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Tests\Fixtures\Attendance\FakeAttendancePermissions;
use Tests\Fixtures\Attendance\FakeAttendanceWorld;
use Tests\Fixtures\Attendance\FixedAttendanceClock;
use Tests\Fixtures\Attendance\InMemoryAttendanceStore;

test('loads eligible roster for date with present defaults or saved entries', function () {
    $store = new InMemoryAttendanceStore;
    $world = new FakeAttendanceWorld;
    $world->years = [[
        'id' => 1,
        'name' => '2026-2027',
        'status' => 'active',
        'startsOn' => '2026-09-16',
        'endsOn' => '2027-07-15',
        'terms' => [
            ['number' => 1, 'startsOn' => '2026-09-16', 'endsOn' => '2026-12-15', 'status' => 'open'],
            ['number' => 2, 'startsOn' => '2027-01-07', 'endsOn' => '2027-03-31', 'status' => 'pending'],
            ['number' => 3, 'startsOn' => '2027-04-05', 'endsOn' => '2027-07-15', 'status' => 'pending'],
        ],
    ]];
    $world->sectionsByYear[1] = [
        ['id' => 10, 'schoolYearId' => 1, 'gradeCode' => 'primaria_3', 'gradeName' => '3.er grado', 'level' => 'primaria', 'letter' => 'A'],
        ['id' => 20, 'schoolYearId' => 1, 'gradeCode' => 'media_1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'A'],
    ];
    $world->curriculum['1:media_1'] = [101];
    $world->subjects = [101 => 'Matemática'];
    $world->students = [
        1 => ['id' => 1, 'fullName' => 'Pérez, Ana', 'identification' => 'V31000001'],
        2 => ['id' => 2, 'fullName' => 'Gómez, Luis', 'identification' => 'V31000002'],
        3 => ['id' => 3, 'fullName' => 'Ruiz, Carla', 'identification' => 'V31000003'],
    ];
    $world->enrollments = [
        ['studentId' => 1, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'primaria_3', 'level' => 'primaria', 'startsOn' => '2026-09-16', 'endsOn' => null, 'isCurrent' => true],
        // Student 2 withdrawn before Oct 15 -> excluded on Oct 15.
        ['studentId' => 2, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'primaria_3', 'level' => 'primaria', 'startsOn' => '2026-09-16', 'endsOn' => '2026-10-10', 'isCurrent' => false],
        // Student 3 withdrawn after Oct 15 -> included on Oct 15.
        ['studentId' => 3, 'schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'primaria_3', 'level' => 'primaria', 'startsOn' => '2026-09-16', 'endsOn' => '2026-10-20', 'isCurrent' => false],
    ];

    $clock = new FixedAttendanceClock(new DateTimeImmutable('2026-10-18 10:00:00'));
    $permissions = new FakeAttendancePermissions(accountId: 5, canRecord: true, canManage: false, isInstitutionWide: false);
    $world->teacherAssignmentsByAccount[5] = [
        'guidedSectionIds' => [10, 20],
        'taughtAssignments' => [],
    ];

    $query = new LoadAttendanceSheetQuery($store, $world, $world, $world, $world, $world, $permissions, $clock);

    // Unrecorded date preloads eligible students (1 and 3) with default 'present'.
    $sheet = $query(1, 10, '2026-10-15');
    expect($sheet->alreadyRecorded)->toBeFalse()
        ->and($sheet->canEdit)->toBeTrue()
        ->and($sheet->requiresCorrectionReason)->toBeFalse()
        ->and(array_map(fn ($r) => [$r->studentId, $r->status], $sheet->rows))->toBe([
            [1, 'present'],
            [3, 'present'],
        ]);

    // Saved session reloads persisted statuses and notes.
    $store->save(AttendanceSession::record(
        1, 1, 10, AttendanceMode::Daily, null, new DateTimeImmutable('2026-10-15'),
        [
            ['studentId' => 1, 'status' => AttendanceStatus::Late, 'note' => 'Tráfico'],
            ['studentId' => 3, 'status' => AttendanceStatus::Absent, 'note' => null],
        ],
        5, $clock->now(),
    ));

    $reloaded = $query(1, 10, '2026-10-15');
    expect($reloaded->alreadyRecorded)->toBeTrue()
        ->and($reloaded->rows[0]->status)->toBe('late')
        ->and($reloaded->rows[0]->note)->toBe('Tráfico')
        ->and($reloaded->rows[1]->status)->toBe('absent');

    // Media General homeroom guide can view subject sheet read-only (Q6).
    $mediaSheet = $query(1, 20, '2026-10-15', 101);
    expect($mediaSheet->canEdit)->toBeFalse()
        ->and($mediaSheet->subjectName)->toBe('Matemática');

    // Subject passed for Primaria or non-curriculum subject in Media rejected.
    expect(fn () => $query(1, 10, '2026-10-15', 101))->toThrow(BusinessRuleViolation::class);
    expect(fn () => $query(1, 20, '2026-10-15', 999))->toThrow(BusinessRuleViolation::class);

    // Teacher outside section denied with AuthorizationDenied.
    $otherTeacher = new FakeAttendancePermissions(accountId: 99, canRecord: true, canManage: false, isInstitutionWide: false);
    $deniedQuery = new LoadAttendanceSheetQuery($store, $world, $world, $world, $world, $world, $otherTeacher, $clock);
    expect(fn () => $deniedQuery(1, 10, '2026-10-15'))->toThrow(AuthorizationDenied::class);
});
