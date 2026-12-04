<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Exact non-negative Venezuelan Bolívar (VES) amount stored strictly in integer cents (PAG-NF01).
 */
final readonly class MoneyVes
{
    public function __construct(
        public int $cents,
    ) {
        if ($cents < 0) {
            throw BusinessRuleViolation::onField('amount', 'El monto en VES no puede ser negativo.');
        }
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function fromDecimalString(string $raw, string $field = 'amount'): self
    {
        $normalized = str_replace(',', '.', trim($raw));

        if (! preg_match('/^\d+(?:\.(\d{1,2}))?$/', $normalized)) {
            throw BusinessRuleViolation::onField($field, 'Indica un monto válido en VES (hasta 2 decimales).');
        }

        [$whole, $frac] = array_pad(explode('.', $normalized, 2), 2, '');
        $frac = str_pad($frac, 2, '0', STR_PAD_RIGHT);
        $cents = ((int) $whole * 100) + (int) $frac;

        return new self($cents);
    }

    public function format(): string
    {
        $whole = intdiv($this->cents, 100);
        $fraction = str_pad((string) ($this->cents % 100), 2, '0', STR_PAD_LEFT);

        return number_format($whole, 0, ',', '.').','.$fraction;
    }
}

