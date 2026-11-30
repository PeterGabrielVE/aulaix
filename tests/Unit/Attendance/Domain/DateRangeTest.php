<?php

declare(strict_types=1);

use AulaX\Attendance\Domain\DateRange;
use AulaX\Shared\Domain\BusinessRuleViolation;

test('validates chronological order and enforces the 31-day maximum range', function () {
    $singleDay = DateRange::of(new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-10-01'));
    expect($singleDay->days())->toBe(1)
        ->and($singleDay->contains(new DateTimeImmutable('2026-10-01')))->toBeTrue()
        ->and($singleDay->contains(new DateTimeImmutable('2026-10-02')))->toBeFalse();

    $maxRange = DateRange::of(new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-10-31'));
    expect($maxRange->days())->toBe(31);

    expect(fn () => DateRange::of(new DateTimeImmutable('2026-10-10'), new DateTimeImmutable('2026-10-09')))
        ->toThrow(BusinessRuleViolation::class);

    expect(fn () => DateRange::of(new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-11-01')))
        ->toThrow(BusinessRuleViolation::class);
});
