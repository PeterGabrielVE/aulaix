<?php

use AulaX\Billing\Domain\Charge;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\DiscountType;
use AulaX\Billing\Domain\Exception\ChargeCannotBeVoided;
use AulaX\Billing\Domain\Exception\OverpaymentRejected;
use AulaX\Billing\Domain\FeeConcept;
use AulaX\Billing\Domain\FeeConceptType;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\StudentDiscount;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * SPEC-022 PAG-R02.1, R02.2, R03.2, R03.3, R03.4, R04.2, R06.3: scholarships,
 * concepts and charge state invariants without negative balances or overpayments.
 */
test('applies scholarships without negative balances and enforces charge payment and void invariants', function () {
    $concept = FeeConcept::create(
        schoolYearId: 1,
        name: 'Mensualidad Primaria',
        type: FeeConceptType::Monthly,
        amountUsd: MoneyUsd::fromDecimalString('80.00'),
        scopeType: FeeConcept::SCOPE_LEVELS,
        scopeValues: ['primaria'],
        dueDay: 10,
    );

    expect($concept->appliesToStudent('primaria', 'primaria_3'))->toBeTrue()
        ->and($concept->appliesToStudent('media_general', 'media_1'))->toBeFalse();

    // Monthly concept without due day is rejected.
    expect(fn () => FeeConcept::create(1, 'Sin día', FeeConceptType::Monthly, MoneyUsd::fromCents(5000)))
        ->toThrow(BusinessRuleViolation::class);

    // 25% scholarship on $80.00 -> $20.00 discount, $60.00 net.
    $scholarship25 = new StudentDiscount(1, 1, 10, null, DiscountType::Percentage, 25, 'Beca excelencia', true, 1);
    $discount = $scholarship25->discountFor($concept->amountUsd);
    expect($discount->cents)->toBe(2000);

    // 100% scholarship or fixed discount exceeding base caps at base and creates a waived charge.
    $fullScholarship = new StudentDiscount(2, 1, 11, null, DiscountType::Percentage, 100, 'Beca completa', true, 1);
    $fixedHuge = new StudentDiscount(3, 1, 12, null, DiscountType::FixedUsd, 50000, 'Exoneración fija', true, 1);

    $waived = Charge::issue(1, 11, 1, '2026-10', 'Octubre', new DateTimeImmutable('2026-10-10'), $concept->amountUsd, $fullScholarship->discountFor($concept->amountUsd));
    expect($waived->status)->toBe(ChargeStatus::Waived)
        ->and($waived->netAmount->cents)->toBe(0)
        ->and($waived->remaining()->cents)->toBe(0)
        ->and($fixedHuge->discountFor($concept->amountUsd)->cents)->toBe(8000);

    // Partial -> Paid -> Overpayment rejected -> Revert payment -> Void.
    $charge = Charge::issue(1, 10, 1, '2026-10', 'Octubre', new DateTimeImmutable('2026-10-10'), $concept->amountUsd, $discount);
    expect($charge->status)->toBe(ChargeStatus::Pending)
        ->and($charge->netAmount->cents)->toBe(6000)
        ->and($charge->isOverdueOn(new DateTimeImmutable('2026-10-15')))->toBeTrue()
        ->and($charge->daysOverdueOn(new DateTimeImmutable('2026-10-15')))->toBe(5);

    $partial = $charge->applyPayment(MoneyUsd::fromCents(2500));
    expect($partial->status)->toBe(ChargeStatus::Partial)
        ->and($partial->remaining()->cents)->toBe(3500);

    // Cannot void while it has approved payments.
    expect(fn () => $partial->void(1, 'Error', new DateTimeImmutable('2026-10-12')))
        ->toThrow(ChargeCannotBeVoided::class);

    // Cannot overpay remaining $35.00.
    expect(fn () => $partial->applyPayment(MoneyUsd::fromCents(3501)))
        ->toThrow(OverpaymentRejected::class);

    $paid = $partial->applyPayment(MoneyUsd::fromCents(3500));
    expect($paid->status)->toBe(ChargeStatus::Paid)
        ->and($paid->remaining()->cents)->toBe(0)
        ->and($paid->isOverdueOn(new DateTimeImmutable('2026-11-01')))->toBeFalse();

    // Reverting payment restores pending status and allows voiding.
    $reverted = $paid->revertPayment(MoneyUsd::fromCents(6000));
    expect($reverted->status)->toBe(ChargeStatus::Pending)
        ->and($reverted->remaining()->cents)->toBe(6000);

    $voided = $reverted->void(1, 'Cargo emitido por error', new DateTimeImmutable('2026-10-13'));
    expect($voided->status)->toBe(ChargeStatus::Voided)
        ->and($voided->remaining()->cents)->toBe(0);
});

