<?php

declare(strict_types=1);

use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\NotificationActorScope;
use AulaX\Notifications\Domain\NotificationScopePolicy;
use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsReason;

test('enforces role and grade scope for summons, guardian responses and announcements', function () {
    $policy = new NotificationScopePolicy;
    $now = new DateTimeImmutable('2026-12-01 09:00:00');
    $future = $now->modify('+3 days');

    $director = new NotificationActorScope(1, true, true, true, false, false);
    $coordinator = new NotificationActorScope(2, true, true, false, true, false, coordinatedGrades: ['media_1']);
    $teacher = new NotificationActorScope(3, true, false, false, false, false, teacherSectionIds: [10]);
    $guardian = new NotificationActorScope(4, false, false, false, false, true, representedStudentIds: [100]);

    $summons = Summons::create(100, 1, 10, 'media_1', 3, $future, 'Dirección', SummonsReason::Academic, 'Conversar', $now);
    $otherSummons = Summons::create(200, 1, 20, 'primaria_1', 1, $future, 'Dirección', SummonsReason::Academic, 'Otro', $now);

    // Summons creation & management scope.
    expect($policy->canCreateSummonsFor($director, 20, 'primaria_1'))->toBeTrue()
        ->and($policy->canCreateSummonsFor($coordinator, 10, 'media_1'))->toBeTrue()
        ->and($policy->canCreateSummonsFor($coordinator, 20, 'primaria_1'))->toBeFalse()
        ->and($policy->canCreateSummonsFor($teacher, 10, 'media_1'))->toBeTrue()
        ->and($policy->canCreateSummonsFor($teacher, 20, 'primaria_1'))->toBeFalse()
        ->and($policy->canCreateSummonsFor($guardian, 10, 'media_1'))->toBeFalse();

    // Guardian responds only to own represented student's summons.
    expect($policy->canRespondAsGuardian($guardian, $summons))->toBeTrue()
        ->and($policy->canRespondAsGuardian($guardian, $otherSummons))->toBeFalse()
        ->and($policy->canViewSummons($guardian, $summons))->toBeTrue()
        ->and($policy->canViewSummons($guardian, $otherSummons))->toBeFalse();

    // Announcements scope: Director everywhere; Coordinator only coordinated grade/section; Teacher denied.
    expect($policy->canSendAnnouncementTo($director, AnnouncementAudience::of('institution', 'both')))->toBeTrue()
        ->and($policy->canSendAnnouncementTo($coordinator, AnnouncementAudience::of('institution', 'both')))->toBeFalse()
        ->and($policy->canSendAnnouncementTo($coordinator, AnnouncementAudience::of('level', 'both', 'media_general')))->toBeFalse()
        ->and($policy->canSendAnnouncementTo($coordinator, AnnouncementAudience::of('grade', 'guardians', null, 'media_1')))->toBeTrue()
        ->and($policy->canSendAnnouncementTo($coordinator, AnnouncementAudience::of('grade', 'guardians', null, 'primaria_1')))->toBeFalse()
        ->and($policy->canSendAnnouncementTo($coordinator, AnnouncementAudience::of('section', 'guardians', null, 'media_1', 10), 'media_1'))->toBeTrue()
        ->and($policy->canSendAnnouncementTo($teacher, AnnouncementAudience::of('section', 'guardians', null, 'media_1', 10), 'media_1'))->toBeFalse();
});
