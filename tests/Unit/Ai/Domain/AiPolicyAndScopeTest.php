<?php

declare(strict_types=1);

use AulaX\Ai\Domain\AiDisabledForInstitution;
use AulaX\Ai\Domain\AiPolicy;
use AulaX\Ai\Domain\AiQuotaExceeded;
use AulaX\Ai\Domain\AiScopePolicy;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * SPEC-021 AIA-R02.1, R02.2, R05.1, R05.2, R07.2, R07.3: monthly AI quota,
 * enablement flag and role/section/grade/subject scope authorization rules.
 */
test('enforces monthly quota, enablement and role/section/subject/grade scope rules', function () {
    $policy = AiPolicy::of(enabled: true, monthlyQuota: 500, periodMonth: '2026-12');
    $policy->assertCanConsume(499);
    expect($policy->remaining(499))->toBe(1)
        ->and(fn () => $policy->assertCanConsume(500))->toThrow(AiQuotaExceeded::class)
        ->and(fn () => AiPolicy::of(false, 500, '2026-12')->assertCanConsume(0))->toThrow(AiDisabledForInstitution::class)
        ->and(fn () => AiPolicy::of(true, -1, '2026-12'))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => AiPolicy::of(true, 100_001, '2026-12'))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => AiPolicy::of(true, 500, 'invalid'))->toThrow(BusinessRuleViolation::class);

    // 1. Guardian / Student without usar-asistente-ia is always denied.
    $guardian = new AiScopePolicy(permissions: [], roles: ['Representante']);
    expect(fn () => $guardian->assertCanUseAi())->toThrow(AuthorizationDenied::class)
        ->and($guardian->canViewInstitutionUsage())->toBeFalse()
        ->and($guardian->canDraftAnnouncements())->toBeFalse();

    // 2. Teacher can access only guided sections and assigned section-subject pairs.
    $teacher = new AiScopePolicy(
        permissions: ['usar-asistente-ia', 'crear-citaciones'],
        roles: ['Docente'],
        guidedSectionIds: [10],
        teachingAssignments: [['sectionId' => 20, 'subjectId' => 5]],
    );
    $teacher->assertCanAccessSectionAsGuideOrManager(10, 'primaria_3');
    $teacher->assertCanAccessSectionSubject(20, 'media_2', 5);
    $teacher->assertCanDraftSummons();

    expect($teacher->canViewInstitutionUsage())->toBeFalse()
        ->and(fn () => $teacher->assertCanAccessSectionAsGuideOrManager(11, 'primaria_3'))->toThrow(AuthorizationDenied::class)
        ->and(fn () => $teacher->assertCanAccessSectionSubject(20, 'media_2', 9))->toThrow(AuthorizationDenied::class)
        ->and(fn () => $teacher->assertCanDraftAnnouncement())->toThrow(AuthorizationDenied::class);

    // 3. Coordinator accesses coordinated grades only.
    $coordinator = new AiScopePolicy(
        permissions: ['usar-asistente-ia', 'enviar-comunicados'],
        roles: ['Coordinador'],
        coordinatedGrades: ['media_1', 'media_2'],
    );
    $coordinator->assertCanAccessSectionAsGuideOrManager(99, 'media_1');
    $coordinator->assertCanAccessSectionSubject(99, 'media_2', 77);
    $coordinator->assertCanDraftAnnouncement();
    expect(fn () => $coordinator->assertCanAccessSectionAsGuideOrManager(50, 'primaria_1'))->toThrow(AuthorizationDenied::class);

    // 4. Director has full scope and institution usage visibility.
    $director = new AiScopePolicy(
        permissions: ['usar-asistente-ia', 'enviar-comunicados', 'crear-citaciones'],
        roles: ['Director'],
    );
    $director->assertCanAccessSectionAsGuideOrManager(50, 'primaria_1');
    $director->assertCanAccessSectionSubject(50, 'media_5', 1);
    expect($director->canViewInstitutionUsage())->toBeTrue();
});
