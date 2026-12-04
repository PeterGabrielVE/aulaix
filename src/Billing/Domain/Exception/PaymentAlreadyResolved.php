<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain\Exception;

use AulaX\Shared\Domain\Conflict;

final class PaymentAlreadyResolved extends Conflict
{
    public static function create(): self
    {
        return new self('Este pago ya fue conciliado o anulado previamente.');
    }
}

