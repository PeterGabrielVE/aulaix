<?php

declare(strict_types=1);

use AulaX\Attendance\Domain\AttendanceActorScope;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceScopePolicy;

test('enforces role and grade scope including read-only homeroom view for Media General guides', function () {
    $policy = new AttendanceScopePolicy;

    $admin = new AttendanceActorScope(
        accountId: 1,
        canRecord: true,
        canManage: true,
        isInstitutionWide: true,
        isCoordinator: false,
    );

    $coordinator = new AttendanceActorScope(
        accountId: 2,
        canRecord: true,
        canManage: true,
        isInstitutionWide: false,
        isCoordinator: true,
        coordinatedGrades: ['primaria_1', 'media_1'],
    );

    $teacher = new AttendanceActorScope(
        accountId: 3,
        canRecord: true,
        canManage: false,
        isInstitutionWide: false,
        isCoordinator: false,
        guidedSectionIds: [10, 20], // 10 = Primaria 1A, 20 = Media 1A (homeroom guide)
        taughtAssignments: [
            ['sectionId' => 20, 'subjectId' => 101], // teaches Math in Media 1A
            ['sectionId' => 21, 'subjectId' => 102], // teaches Physics in Media 2A
        ],
    );

    $guardian = new AttendanceActorScope(
        accountId: 4,
        canRecord: false,
        canManage: false,
        isInstitutionWide: false,
        isCoordinator: false,
    );

    // Admin / Director: full access everywhere.
    expect($policy->canRecordIn($admin, 99, 'media_5', AttendanceMode::BySubject, 999))->toBeTrue()
        ->and($policy->canEditClosedTerm($admin, 'media_5'))->toBeTrue()
        ->and($policy->canManageInGrade($admin, 'media_5'))->toBeTrue();

    // Coordinator: only coordinated grades.
    expect($policy->canRecordIn($coordinator, 10, 'primaria_1', AttendanceMode::Daily, null))->toBeTrue()
        ->and($policy->canManageInGrade($coordinator, 'media_1'))->toBeTrue()
        ->and($policy->canRecordIn($coordinator, 30, 'media_2', AttendanceMode::BySubject, 101))->toBeFalse()
        ->and($policy->canEditClosedTerm($coordinator, 'media_2'))->toBeFalse();

    // Teacher: guided in Primaria, taught subject in Media, read-only homeroom in Media (Q6).
    expect($policy->canRecordIn($teacher, 10, 'primaria_1', AttendanceMode::Daily, null))->toBeTrue()
        ->and($policy->canRecordIn($teacher, 11, 'primaria_1', AttendanceMode::Daily, null))->toBeFalse()
        ->and($policy->canRecordIn($teacher, 20, 'media_1', AttendanceMode::BySubject, 101))->toBeTrue()
        ->and($policy->canRecordIn($teacher, 20, 'media_1', AttendanceMode::BySubject, 105))->toBeFalse()
        ->and($policy->canViewSheet($teacher, 20, 'media_1', AttendanceMode::BySubject, 105))->toBeTrue()
        ->and($policy->canViewSection($teacher, 20, 'media_1', AttendanceMode::BySubject))->toBeTrue()
        ->and($policy->canViewSection($teacher, 21, 'media_2', AttendanceMode::BySubject))->toBeTrue()
        ->and($policy->canViewSection($teacher, 22, 'media_2', AttendanceMode::BySubject))->toBeFalse()
        ->and($policy->canEditClosedTerm($teacher, 'primaria_1'))->toBeFalse()
        ->and($policy->canManageInGrade($teacher, 'primaria_1'))->toBeFalse();

    // Guardian / unauthorized: denied everywhere.
    expect($policy->canRecordIn($guardian, 10, 'primaria_1', AttendanceMode::Daily, null))->toBeFalse()
        ->and($policy->canViewSection($guardian, 10, 'primaria_1', AttendanceMode::Daily))->toBeFalse()
        ->and($policy->canManageInGrade($guardian, 'primaria_1'))->toBeFalse();
});
