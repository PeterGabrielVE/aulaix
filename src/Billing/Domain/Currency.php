<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

enum Currency: string
{
    case USD = 'USD';
    case VES = 'VES';

    public static function fromInput(string $value): self
    {
        return self::tryFrom(strtoupper(trim($value)))
            ?? throw BusinessRuleViolation::onField('currency', 'Elige una moneda válida (USD o VES).');
    }
}

