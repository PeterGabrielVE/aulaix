<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Billing\Domain\Exception\ChargeCannotBeVoided;
use AulaX\Billing\Domain\Exception\OverpaymentRejected;
use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Accounts-receivable charge for one student, concept and period (PAG-R03, R04, R06.3).
 */
final readonly class Charge
{
    public function __construct(
        public ?int $id,
        public int $schoolYearId,
        public int $studentId,
        public int $conceptId,
        public string $periodKey,
        public string $description,
        public DateTimeImmutable $dueDate,
        public MoneyUsd $baseAmount,
        public MoneyUsd $discountAmount,
        public MoneyUsd $netAmount,
        public MoneyUsd $paidAmount,
        public ChargeStatus $status,
        public ?DateTimeImmutable $voidedAt = null,
        public ?int $voidedBy = null,
        public ?string $voidReason = null,
    ) {
        if (trim($periodKey) === '' || mb_strlen($periodKey) > 40) {
            throw BusinessRuleViolation::onField('period_key', 'Indica un período válido (máximo 40 caracteres).');
        }

        if (trim($description) === '' || mb_strlen($description) > 160) {
            throw BusinessRuleViolation::onField('description', 'La descripción del cargo es obligatoria (máximo 160 caracteres).');
        }

        if (! $baseAmount->isPositive()) {
            throw BusinessRuleViolation::onField('base_amount', 'El monto base del cargo debe ser positivo.');
        }

        if ($discountAmount->cents > $baseAmount->cents) {
            throw BusinessRuleViolation::onField('discount', 'El descuento no puede superar el monto base del cargo.');
        }

        if ($netAmount->cents !== ($baseAmount->cents - $discountAmount->cents)) {
            throw BusinessRuleViolation::onField('net_amount', 'El monto neto debe coincidir con el monto base menos el descuento.');
        }

        if ($paidAmount->cents > $netAmount->cents) {
            throw OverpaymentRejected::forCharge($id ?? 0);
        }
    }

    public static function issue(
        int $schoolYearId,
        int $studentId,
        int $conceptId,
        string $periodKey,
        string $description,
        DateTimeImmutable $dueDate,
        MoneyUsd $baseAmount,
        MoneyUsd $discountAmount,
    ): self {
        $cappedDiscount = MoneyUsd::fromCents(min($baseAmount->cents, $discountAmount->cents));
        $net = $baseAmount->subtract($cappedDiscount);
        $status = $net->isZero() ? ChargeStatus::Waived : ChargeStatus::Pending;

        return new self(
            id: null,
            schoolYearId: $schoolYearId,
            studentId: $studentId,
            conceptId: $conceptId,
            periodKey: trim($periodKey),
            description: trim($description),
            dueDate: $dueDate,
            baseAmount: $baseAmount,
            discountAmount: $cappedDiscount,
            netAmount: $net,
            paidAmount: MoneyUsd::zero(),
            status: $status,
        );
    }

    public function remaining(): MoneyUsd
    {
        if ($this->status === ChargeStatus::Voided || $this->status === ChargeStatus::Waived) {
            return MoneyUsd::zero();
        }

        return $this->netAmount->subtract($this->paidAmount);
    }

    public function isOverdueOn(DateTimeImmutable $today): bool
    {
        if (! $this->status->isCollectible()) {
            return false;
        }

        return $this->dueDate->format('Y-m-d') < $today->format('Y-m-d');
    }

    public function daysOverdueOn(DateTimeImmutable $today): int
    {
        if (! $this->isOverdueOn($today)) {
            return 0;
        }

        $dueMidnight = new DateTimeImmutable($this->dueDate->format('Y-m-d'));
        $todayMidnight = new DateTimeImmutable($today->format('Y-m-d'));

        return (int) $dueMidnight->diff($todayMidnight)->days;
    }

    public function applyPayment(MoneyUsd $amount): self
    {
        if (! $this->status->isCollectible() || ! $amount->isPositive()) {
            throw OverpaymentRejected::forCharge($this->id ?? 0);
        }

        if ($amount->cents > $this->remaining()->cents) {
            throw OverpaymentRejected::forCharge($this->id ?? 0);
        }

        $newPaid = $this->paidAmount->add($amount);
        $newStatus = $newPaid->cents === $this->netAmount->cents
            ? ChargeStatus::Paid
            : ChargeStatus::Partial;

        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            studentId: $this->studentId,
            conceptId: $this->conceptId,
            periodKey: $this->periodKey,
            description: $this->description,
            dueDate: $this->dueDate,
            baseAmount: $this->baseAmount,
            discountAmount: $this->discountAmount,
            netAmount: $this->netAmount,
            paidAmount: $newPaid,
            status: $newStatus,
            voidedAt: $this->voidedAt,
            voidedBy: $this->voidedBy,
            voidReason: $this->voidReason,
        );
    }

    public function revertPayment(MoneyUsd $amount): self
    {
        if ($this->status === ChargeStatus::Voided) {
            throw BusinessRuleViolation::onField('charge', 'No se puede revertir un abono sobre un cargo anulado.');
        }

        if (! $amount->isPositive() || $amount->cents > $this->paidAmount->cents) {
            throw BusinessRuleViolation::onField('amount', 'El monto a revertir supera lo abonado en el cargo.');
        }

        $newPaid = $this->paidAmount->subtract($amount);
        $newStatus = $newPaid->isZero()
            ? ($this->netAmount->isZero() ? ChargeStatus::Waived : ChargeStatus::Pending)
            : ChargeStatus::Partial;

        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            studentId: $this->studentId,
            conceptId: $this->conceptId,
            periodKey: $this->periodKey,
            description: $this->description,
            dueDate: $this->dueDate,
            baseAmount: $this->baseAmount,
            discountAmount: $this->discountAmount,
            netAmount: $this->netAmount,
            paidAmount: $newPaid,
            status: $newStatus,
            voidedAt: $this->voidedAt,
            voidedBy: $this->voidedBy,
            voidReason: $this->voidReason,
        );
    }

    public function void(int $actorId, string $reason, DateTimeImmutable $now): self
    {
        if ($this->status === ChargeStatus::Voided) {
            throw ChargeCannotBeVoided::alreadyVoided();
        }

        if ($this->paidAmount->isPositive()) {
            throw ChargeCannotBeVoided::hasApprovedPayments();
        }

        $trimmed = trim($reason);

        if ($trimmed === '' || mb_strlen($trimmed) > 255) {
            throw BusinessRuleViolation::onField('reason', 'Indica un motivo para anular el cargo (máximo 255 caracteres).');
        }

        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            studentId: $this->studentId,
            conceptId: $this->conceptId,
            periodKey: $this->periodKey,
            description: $this->description,
            dueDate: $this->dueDate,
            baseAmount: $this->baseAmount,
            discountAmount: $this->discountAmount,
            netAmount: $this->netAmount,
            paidAmount: $this->paidAmount,
            status: ChargeStatus::Voided,
            voidedAt: $now,
            voidedBy: $actorId,
            voidReason: $trimmed,
        );
    }
}

