<?php

declare(strict_types=1);

use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsReason;
use AulaX\Notifications\Domain\SummonsStatus;
use AulaX\Shared\Domain\BusinessRuleViolation;

test('enforces summons lifecycle transitions, future dates and immutable final states', function () {
    $now = new DateTimeImmutable('2026-12-01 09:00:00');
    $future = new DateTimeImmutable('2026-12-05 10:00:00');
    $laterFuture = new DateTimeImmutable('2026-12-08 11:00:00');

    // Past date rejected.
    expect(fn () => Summons::create(1, 1, 10, 'media_1', 2, $now->modify('-1 hour'), 'Dirección', SummonsReason::Academic, 'Seguimiento', $now))
        ->toThrow(BusinessRuleViolation::class);

    // Empty or oversized location/detail rejected.
    expect(fn () => Summons::create(1, 1, 10, 'media_1', 2, $future, '   ', SummonsReason::Academic, 'Seguimiento', $now))
        ->toThrow(BusinessRuleViolation::class);
    expect(fn () => Summons::create(1, 1, 10, 'media_1', 2, $future, 'Dirección', SummonsReason::Academic, str_repeat('a', 501), $now))
        ->toThrow(BusinessRuleViolation::class);

    $summons = Summons::create(1, 1, 10, 'media_1', 2, $future, 'Coordinación', SummonsReason::Attendance, 'Inasistencias reiteradas', $now);
    expect($summons->status())->toBe(SummonsStatus::Pending);

    // Guardian requests reschedule -> staff reschedules -> back to pending.
    $summons->requestReschedule(50, 'Trabajo hasta las 10am', $now->modify('+1 hour'));
    expect($summons->rescheduleRequestNote())->toBe('Trabajo hasta las 10am');

    $reason = $summons->reschedule($laterFuture, 'Sala de reuniones', 'Acordado con representante', $now->modify('+2 hours'));
    expect($reason)->toBe('Acordado con representante')
        ->and($summons->status())->toBe(SummonsStatus::Pending)
        ->and($summons->location())->toBe('Sala de reuniones')
        ->and($summons->rescheduleRequestNote())->toBeNull();

    // Guardian confirms -> status confirmed -> cannot confirm again.
    $summons->confirm(50, $now->modify('+3 hours'));
    expect($summons->status())->toBe(SummonsStatus::Confirmed)
        ->and($summons->confirmedBy())->toBe(50);

    expect(fn () => $summons->confirm(50, $now->modify('+4 hours')))
        ->toThrow(BusinessRuleViolation::class);

    // Staff closes as attended with meeting notes -> final state is immutable.
    $summons->close(SummonsStatus::Attended, 'Compromiso de asistencia diaria', 2, $now->modify('+5 days'));
    expect($summons->status())->toBe(SummonsStatus::Attended)
        ->and($summons->outcomeNotes())->toBe('Compromiso de asistencia diaria');

    expect(fn () => $summons->cancel('Motivo', 2, $now->modify('+6 days')))->toThrow(BusinessRuleViolation::class);
    expect(fn () => $summons->reschedule($laterFuture->modify('+2 days'), null, 'Cambio', $now->modify('+6 days')))->toThrow(BusinessRuleViolation::class);
    expect(fn () => $summons->confirm(50, $now->modify('+6 days')))->toThrow(BusinessRuleViolation::class);

    // Cancel requires mandatory reason and reaches immutable cancelled state.
    $toCancel = Summons::create(1, 1, 10, 'media_1', 2, $future, 'Dirección', SummonsReason::Conduct, 'Conversar', $now);
    expect(fn () => $toCancel->cancel('', 2, $now->modify('+1 hour')))->toThrow(BusinessRuleViolation::class);
    $toCancel->cancel('Reunión resuelta por teléfono', 2, $now->modify('+1 hour'));
    expect($toCancel->status())->toBe(SummonsStatus::Cancelled)
        ->and($toCancel->cancelReason())->toBe('Reunión resuelta por teléfono');
    expect(fn () => $toCancel->close(SummonsStatus::NoShow, null, 2, $now->modify('+2 hours')))->toThrow(BusinessRuleViolation::class);
});
