<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain\Exception;

use AulaX\Shared\Domain\BusinessRuleViolation;

final class OverpaymentRejected extends BusinessRuleViolation
{
    public static function forCharge(int $chargeId): self
    {
        return self::onField('allocations', "El monto asignado excede el saldo pendiente del cargo #{$chargeId}.");
    }

    public static function allocationMismatch(): self
    {
        return self::onField('allocations', 'La suma de los montos asignados a los cargos debe coincidir exactamente con el equivalente en USD del pago.');
    }
}

