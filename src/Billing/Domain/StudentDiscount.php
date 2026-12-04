<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Student scholarship or fixed-amount USD discount for a school year (PAG-R03.2).
 */
final readonly class StudentDiscount
{
    public function __construct(
        public ?int $id,
        public int $schoolYearId,
        public int $studentId,
        public ?int $conceptId,
        public DiscountType $discountType,
        public int $value,
        public string $reason,
        public bool $active,
        public int $createdBy,
    ) {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '' || mb_strlen($trimmedReason) > 255) {
            throw BusinessRuleViolation::onField('reason', 'Indica el motivo de la beca o descuento (máximo 255 caracteres).');
        }

        if ($discountType === DiscountType::Percentage) {
            if ($value < 1 || $value > 100) {
                throw BusinessRuleViolation::onField('value', 'El porcentaje de beca debe estar entre 1 % y 100 %.');
            }
        } elseif ($value <= 0) {
            throw BusinessRuleViolation::onField('value', 'El monto fijo del descuento debe ser mayor que cero.');
        }
    }

    public function appliesToConcept(int $conceptId): bool
    {
        return $this->active && ($this->conceptId === null || $this->conceptId === $conceptId);
    }

    /**
     * Calculates the integer USD cents discounted from $baseAmount using deterministic half-up rounding,
     * capped at $baseAmount so net charges are never negative (PAG-R03.2, PAG-NF01).
     */
    public function discountFor(MoneyUsd $baseAmount): MoneyUsd
    {
        if (! $this->active || $baseAmount->isZero()) {
            return MoneyUsd::zero();
        }

        $discountCents = match ($this->discountType) {
            DiscountType::Percentage => intdiv(($baseAmount->cents * $this->value) + 50, 100),
            DiscountType::FixedUsd => $this->value,
        };

        return MoneyUsd::fromCents(min($baseAmount->cents, $discountCents));
    }

    public function revoke(): self
    {
        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            studentId: $this->studentId,
            conceptId: $this->conceptId,
            discountType: $this->discountType,
            value: $this->value,
            reason: $this->reason,
            active: false,
            createdBy: $this->createdBy,
        );
    }
}

