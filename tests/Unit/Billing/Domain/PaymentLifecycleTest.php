<?php

use AulaX\Billing\Domain\BillingPolicy;
use AulaX\Billing\Domain\Currency;
use AulaX\Billing\Domain\Exception\BillingNotEnabledForInstitution;
use AulaX\Billing\Domain\Exception\OverpaymentRejected;
use AulaX\Billing\Domain\Exception\PaymentAlreadyResolved;
use AulaX\Billing\Domain\ExchangeRate;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\Payment;
use AulaX\Billing\Domain\PaymentAllocation;
use AulaX\Billing\Domain\PaymentMethod;
use AulaX\Billing\Domain\PaymentReceipt;
use AulaX\Billing\Domain\PaymentStatus;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * SPEC-022 PAG-R01.1, R01.3, R04.1, R05.5, R06.1, R06.3: payment creation,
 * currency/rate rules, reconciliation transitions, receipt formatting and policy.
 */
test('validates allocations, currency rates, approval/rejection/void transitions and billing policy', function () {
    $now = new DateTimeImmutable('2026-10-15 10:00:00');
    $rate = ExchangeRate::fromDecimalString('50.0000');

    // Public institution is blocked (404); private/subvencionada enforces view vs manage (403).
    expect(fn () => (new BillingPolicy('publica', true, true))->assertEnabled())
        ->toThrow(BillingNotEnabledForInstitution::class)
        ->and(fn () => (new BillingPolicy('privada', true, false))->assertCanManage())
        ->toThrow(AuthorizationDenied::class)
        ->and(fn () => (new BillingPolicy('subvencionada', false, false))->assertCanView())
        ->toThrow(AuthorizationDenied::class);

    (new BillingPolicy('subvencionada', true, false))->assertCanView();
    (new BillingPolicy('privada', false, true))->assertCanManage();

    // VES payment without exchange rate is rejected; non-cash without reference is rejected.
    expect(fn () => Payment::directFromCashier(
        1, 10, PaymentMethod::PagoMovil, Currency::VES, 500000, null, 'REF-1', $now, null,
        [new PaymentAllocation(1, MoneyUsd::fromCents(10000))], 1, $now,
    ))->toThrow(BusinessRuleViolation::class);

    expect(fn () => Payment::directFromCashier(
        1, 10, PaymentMethod::BankTransfer, Currency::USD, 5000, null, '   ', $now, null,
        [new PaymentAllocation(1, MoneyUsd::fromCents(5000))], 1, $now,
    ))->toThrow(BusinessRuleViolation::class);

    // Allocation sum must match USD equivalent exactly.
    expect(fn () => Payment::directFromCashier(
        1, 10, PaymentMethod::CashUsd, Currency::USD, 5000, null, null, $now, null,
        [new PaymentAllocation(1, MoneyUsd::fromCents(4999))], 1, $now,
    ))->toThrow(OverpaymentRejected::class);

    // Guardian-reported VES payment (2500.00 VES / 50.00 = 50.00 USD) -> approve -> void.
    $reported = Payment::reportedByGuardian(
        schoolYearId: 1,
        studentId: 10,
        method: PaymentMethod::PagoMovil,
        currency: Currency::VES,
        originalAmountCents: 250000,
        exchangeRate: $rate,
        reference: 'PM-998877',
        paidOn: $now,
        notes: 'Pago octubre',
        allocations: [new PaymentAllocation(1, MoneyUsd::fromCents(5000))],
        guardianAccountId: 20,
    );

    expect($reported->status)->toBe(PaymentStatus::PendingVerification)
        ->and($reported->usdEquivalent->cents)->toBe(5000);

    $approved = $reported->approve(1, $now);
    expect($approved->status)->toBe(PaymentStatus::Approved);

    // Double approval or rejection throws PaymentAlreadyResolved (409).
    expect(fn () => $approved->approve(1, $now))->toThrow(PaymentAlreadyResolved::class)
        ->and(fn () => $approved->reject(1, 'Duplicado', $now))->toThrow(PaymentAlreadyResolved::class);

    $voided = $approved->void(1, 'Transferencia reversada por banco', $now);
    expect($voided->status)->toBe(PaymentStatus::Voided)
        ->and(fn () => $voided->void(1, 'Otra vez', $now))->toThrow(PaymentAlreadyResolved::class);

    $receipt = PaymentReceipt::issue(1, 7, 'receipts/r.pdf', str_repeat('a', 64), 1024, 1, $now);
    expect($receipt->formattedNumber)->toBe('REC-000007')
        ->and($receipt->void('Pago anulado', $now)->status)->toBe(PaymentReceipt::STATUS_VOIDED);
});

