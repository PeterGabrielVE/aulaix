<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Billing\Domain\Exception\OverpaymentRejected;
use AulaX\Billing\Domain\Exception\PaymentAlreadyResolved;
use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Payment aggregate: direct cashier collection or guardian-reported payment awaiting
 * reconciliation, immutable currency/rate/equivalent snapshot and audit-safe transitions.
 */
final readonly class Payment
{
    public const string SOURCE_CASHIER = 'cashier';

    public const string SOURCE_GUARDIAN_PORTAL = 'guardian_portal';

    /**
     * @param  list<PaymentAllocation>  $allocations
     */
    public function __construct(
        public ?int $id,
        public int $schoolYearId,
        public int $studentId,
        public string $source,
        public PaymentStatus $status,
        public PaymentMethod $method,
        public Currency $currency,
        public int $originalAmountCents,
        public ?ExchangeRate $exchangeRate,
        public MoneyUsd $usdEquivalent,
        public ?string $reference,
        public DateTimeImmutable $paidOn,
        public ?string $notes,
        public array $allocations,
        public int $submittedBy,
        public ?string $evidencePath = null,
        public ?string $evidenceMime = null,
        public ?int $evidenceBytes = null,
        public ?int $reviewedBy = null,
        public ?DateTimeImmutable $reviewedAt = null,
        public ?string $rejectionReason = null,
        public ?int $voidedBy = null,
        public ?DateTimeImmutable $voidedAt = null,
        public ?string $voidReason = null,
    ) {
        if (! in_array($source, [self::SOURCE_CASHIER, self::SOURCE_GUARDIAN_PORTAL], true)) {
            throw BusinessRuleViolation::onField('source', 'Origen de pago no válido.');
        }

        if ($originalAmountCents <= 0) {
            throw BusinessRuleViolation::onField('amount', 'El monto del pago debe ser mayor que cero.');
        }

        if ($currency === Currency::VES && $exchangeRate === null) {
            throw BusinessRuleViolation::onField('exchange_rate', 'Los pagos en bolívares (VES) requieren indicar la tasa de cambio aplicada.');
        }

        if ($currency === Currency::USD && $exchangeRate !== null) {
            throw BusinessRuleViolation::onField('exchange_rate', 'Los pagos en USD no requieren tasa de cambio.');
        }

        if (! $usdEquivalent->isPositive()) {
            throw BusinessRuleViolation::onField('amount', 'El equivalente en USD del pago debe ser mayor que cero.');
        }

        $cleanReference = $reference !== null ? trim($reference) : '';

        if ($method->requiresReference() && $cleanReference === '') {
            throw BusinessRuleViolation::onField('reference', 'Este método de pago exige un número de referencia.');
        }

        if ($cleanReference !== '' && mb_strlen($cleanReference) > 120) {
            throw BusinessRuleViolation::onField('reference', 'La referencia no puede superar los 120 caracteres.');
        }

        if ($notes !== null && mb_strlen($notes) > 500) {
            throw BusinessRuleViolation::onField('notes', 'Las observaciones no pueden superar los 500 caracteres.');
        }

        if ($allocations === []) {
            throw BusinessRuleViolation::onField('allocations', 'Selecciona al menos un cargo para aplicar el pago.');
        }

        $seenCharges = [];
        $allocatedSum = 0;

        foreach ($allocations as $allocation) {
            if (isset($seenCharges[$allocation->chargeId])) {
                throw BusinessRuleViolation::onField('allocations', 'No se puede repetir el mismo cargo en un mismo pago.');
            }

            $seenCharges[$allocation->chargeId] = true;
            $allocatedSum += $allocation->amountUsd->cents;
        }

        if ($allocatedSum !== $usdEquivalent->cents) {
            throw OverpaymentRejected::allocationMismatch();
        }
    }

    /**
     * @param  list<PaymentAllocation>  $allocations
     */
    public static function directFromCashier(
        int $schoolYearId,
        int $studentId,
        PaymentMethod $method,
        Currency $currency,
        int $originalAmountCents,
        ?ExchangeRate $exchangeRate,
        ?string $reference,
        DateTimeImmutable $paidOn,
        ?string $notes,
        array $allocations,
        int $actorId,
        DateTimeImmutable $now,
    ): self {
        $usdEquivalent = self::computeUsdEquivalent($currency, $originalAmountCents, $exchangeRate);

        return new self(
            id: null,
            schoolYearId: $schoolYearId,
            studentId: $studentId,
            source: self::SOURCE_CASHIER,
            status: PaymentStatus::Approved,
            method: $method,
            currency: $currency,
            originalAmountCents: $originalAmountCents,
            exchangeRate: $currency === Currency::VES ? $exchangeRate : null,
            usdEquivalent: $usdEquivalent,
            reference: self::normalizeNullable($reference),
            paidOn: $paidOn,
            notes: self::normalizeNullable($notes),
            allocations: $allocations,
            submittedBy: $actorId,
            reviewedBy: $actorId,
            reviewedAt: $now,
        );
    }

    /**
     * @param  list<PaymentAllocation>  $allocations
     */
    public static function reportedByGuardian(
        int $schoolYearId,
        int $studentId,
        PaymentMethod $method,
        Currency $currency,
        int $originalAmountCents,
        ?ExchangeRate $exchangeRate,
        ?string $reference,
        DateTimeImmutable $paidOn,
        ?string $notes,
        array $allocations,
        int $guardianAccountId,
        ?string $evidencePath = null,
        ?string $evidenceMime = null,
        ?int $evidenceBytes = null,
    ): self {
        $usdEquivalent = self::computeUsdEquivalent($currency, $originalAmountCents, $exchangeRate);

        return new self(
            id: null,
            schoolYearId: $schoolYearId,
            studentId: $studentId,
            source: self::SOURCE_GUARDIAN_PORTAL,
            status: PaymentStatus::PendingVerification,
            method: $method,
            currency: $currency,
            originalAmountCents: $originalAmountCents,
            exchangeRate: $currency === Currency::VES ? $exchangeRate : null,
            usdEquivalent: $usdEquivalent,
            reference: self::normalizeNullable($reference),
            paidOn: $paidOn,
            notes: self::normalizeNullable($notes),
            allocations: $allocations,
            submittedBy: $guardianAccountId,
            evidencePath: $evidencePath,
            evidenceMime: $evidenceMime,
            evidenceBytes: $evidenceBytes,
        );
    }

    public static function computeUsdEquivalent(
        Currency $currency,
        int $originalAmountCents,
        ?ExchangeRate $exchangeRate,
    ): MoneyUsd {
        if ($originalAmountCents <= 0) {
            throw BusinessRuleViolation::onField('amount', 'El monto del pago debe ser mayor que cero.');
        }

        if ($currency === Currency::USD) {
            return MoneyUsd::fromCents($originalAmountCents);
        }

        if ($exchangeRate === null) {
            throw BusinessRuleViolation::onField('exchange_rate', 'Los pagos en bolívares (VES) requieren indicar la tasa de cambio aplicada.');
        }

        $usd = $exchangeRate->toUsd(MoneyVes::fromCents($originalAmountCents));

        if (! $usd->isPositive()) {
            throw BusinessRuleViolation::onField('amount', 'El monto en bolívares equivale a 0,00 USD con la tasa indicada.');
        }

        return $usd;
    }

    public function approve(int $reviewerId, DateTimeImmutable $now): self
    {
        if ($this->status !== PaymentStatus::PendingVerification) {
            throw PaymentAlreadyResolved::create();
        }

        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            studentId: $this->studentId,
            source: $this->source,
            status: PaymentStatus::Approved,
            method: $this->method,
            currency: $this->currency,
            originalAmountCents: $this->originalAmountCents,
            exchangeRate: $this->exchangeRate,
            usdEquivalent: $this->usdEquivalent,
            reference: $this->reference,
            paidOn: $this->paidOn,
            notes: $this->notes,
            allocations: $this->allocations,
            submittedBy: $this->submittedBy,
            evidencePath: $this->evidencePath,
            evidenceMime: $this->evidenceMime,
            evidenceBytes: $this->evidenceBytes,
            reviewedBy: $reviewerId,
            reviewedAt: $now,
        );
    }

    public function reject(int $reviewerId, string $reason, DateTimeImmutable $now): self
    {
        if ($this->status !== PaymentStatus::PendingVerification) {
            throw PaymentAlreadyResolved::create();
        }

        $trimmed = trim($reason);

        if ($trimmed === '' || mb_strlen($trimmed) > 255) {
            throw BusinessRuleViolation::onField('reason', 'Indica el motivo del rechazo (máximo 255 caracteres).');
        }

        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            studentId: $this->studentId,
            source: $this->source,
            status: PaymentStatus::Rejected,
            method: $this->method,
            currency: $this->currency,
            originalAmountCents: $this->originalAmountCents,
            exchangeRate: $this->exchangeRate,
            usdEquivalent: $this->usdEquivalent,
            reference: $this->reference,
            paidOn: $this->paidOn,
            notes: $this->notes,
            allocations: $this->allocations,
            submittedBy: $this->submittedBy,
            evidencePath: $this->evidencePath,
            evidenceMime: $this->evidenceMime,
            evidenceBytes: $this->evidenceBytes,
            reviewedBy: $reviewerId,
            reviewedAt: $now,
            rejectionReason: $trimmed,
        );
    }

    public function void(int $actorId, string $reason, DateTimeImmutable $now): self
    {
        if ($this->status !== PaymentStatus::Approved) {
            throw PaymentAlreadyResolved::create();
        }

        $trimmed = trim($reason);

        if ($trimmed === '' || mb_strlen($trimmed) > 255) {
            throw BusinessRuleViolation::onField('reason', 'Indica un motivo para anular el pago (máximo 255 caracteres).');
        }

        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            studentId: $this->studentId,
            source: $this->source,
            status: PaymentStatus::Voided,
            method: $this->method,
            currency: $this->currency,
            originalAmountCents: $this->originalAmountCents,
            exchangeRate: $this->exchangeRate,
            usdEquivalent: $this->usdEquivalent,
            reference: $this->reference,
            paidOn: $this->paidOn,
            notes: $this->notes,
            allocations: $this->allocations,
            submittedBy: $this->submittedBy,
            evidencePath: $this->evidencePath,
            evidenceMime: $this->evidenceMime,
            evidenceBytes: $this->evidenceBytes,
            reviewedBy: $this->reviewedBy,
            reviewedAt: $this->reviewedAt,
            rejectionReason: $this->rejectionReason,
            voidedBy: $actorId,
            voidedAt: $now,
            voidReason: $trimmed,
        );
    }

    private static function normalizeNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}

