<?php

use AulaX\Billing\Domain\ExchangeRate;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\MoneyVes;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * SPEC-022 PAG-NF01, PAG-R04.1: pure integer monetary arithmetic for USD, VES
 * and fixed-scale 4-decimal exchange rates with deterministic half-up rounding.
 */
test('operates USD and VES in integer cents and converts with deterministic half-up rounding', function () {
    $usd = MoneyUsd::fromDecimalString('45.50');
    $extra = MoneyUsd::fromDecimalString('10,25');

    expect($usd->cents)->toBe(4550)
        ->and($extra->cents)->toBe(1025)
        ->and($usd->add($extra)->cents)->toBe(5575)
        ->and($usd->add($extra)->format())->toBe('55,75')
        ->and($usd->subtract($extra)->cents)->toBe(3525);

    expect(fn () => MoneyUsd::fromCents(-1))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => MoneyUsd::fromDecimalString('12.345'))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => $extra->subtract($usd))->toThrow(BusinessRuleViolation::class);

    $rate = ExchangeRate::fromDecimalString('46.2500');
    expect($rate->scaled)->toBe(462500)
        ->and($rate->format())->toBe('46,2500')
        ->and($rate->decimalInputString())->toBe('46.2500');

    // Exact conversion: 4625.00 VES / 46.2500 = 100.00 USD (10 000 cents).
    expect($rate->toUsd(MoneyVes::fromDecimalString('4625.00'))->cents)->toBe(10000);

    // Deterministic half-up rounding: 100.00 VES / 3.0000 = 33.3333... -> 3333 cents.
    $rate3 = ExchangeRate::fromDecimalString('3');
    expect($rate3->toUsd(MoneyVes::fromDecimalString('100.00'))->cents)->toBe(3333);

    // Halfway case: 50.00 VES / 100.0000 = 0.50 USD -> 50 cents; 1.00 VES / 200.0000 = 0.005 USD -> 1 cent.
    $rate200 = ExchangeRate::fromDecimalString('200');
    expect($rate200->toUsd(MoneyVes::fromDecimalString('1.00'))->cents)->toBe(1);

    expect(fn () => ExchangeRate::fromDecimalString('0'))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => ExchangeRate::fromDecimalString('46.12345'))->toThrow(BusinessRuleViolation::class);
});

