<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

final readonly class PaymentAllocation
{
    public function __construct(
        public int $chargeId,
        public MoneyUsd $amountUsd,
    ) {
        if ($chargeId < 1) {
            throw BusinessRuleViolation::onField('allocations', 'El cargo seleccionado no es válido.');
        }

        if (! $amountUsd->isPositive()) {
            throw BusinessRuleViolation::onField('allocations', 'Cada monto asignado a un cargo debe ser mayor que cero.');
        }
    }
}

