<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain\Exception;

use AulaX\Shared\Domain\NotFound;

final class BillingNotEnabledForInstitution extends NotFound
{
    public static function create(): self
    {
        return new self('El módulo de Pagos no está habilitado para este tipo de plantel.');
    }
}

