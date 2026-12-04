<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

enum DiscountType: string
{
    case Percentage = 'percentage';
    case FixedUsd = 'fixed_usd';

    public static function fromInput(string $value): self
    {
        return self::tryFrom(trim($value))
            ?? throw BusinessRuleViolation::onField('discount_type', 'Elige un tipo de beca o descuento válido.');
    }
}

