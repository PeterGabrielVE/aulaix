<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain\Exception;

use AulaX\Shared\Domain\BusinessRuleViolation;

final class ChargeCannotBeVoided extends BusinessRuleViolation
{
    public static function hasApprovedPayments(): self
    {
        return self::onField('charge', 'No puedes anular un cargo con pagos aprobados vigentes; anula primero sus pagos.');
    }

    public static function alreadyVoided(): self
    {
        return self::onField('charge', 'Este cargo ya se encuentra anulado.');
    }
}

