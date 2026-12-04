<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Exact non-negative USD amount stored strictly in integer cents (PAG-NF01).
 */
final readonly class MoneyUsd
{
    public function __construct(
        public int $cents,
    ) {
        if ($cents < 0) {
            throw BusinessRuleViolation::onField('amount', 'El monto en USD no puede ser negativo.');
        }
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    /**
     * Parses a decimal string such as "45", "45.5", "45.50" or "45,50" into exact integer cents.
     */
    public static function fromDecimalString(string $raw, string $field = 'amount'): self
    {
        $normalized = str_replace(',', '.', trim($raw));

        if (! preg_match('/^\d+(?:\.(\d{1,2}))?$/', $normalized, $matches)) {
            throw BusinessRuleViolation::onField($field, 'Indica un monto válido en USD (hasta 2 decimales).');
        }

        [$whole, $frac] = array_pad(explode('.', $normalized, 2), 2, '');
        $frac = str_pad($frac, 2, '0', STR_PAD_RIGHT);
        $cents = ((int) $whole * 100) + (int) $frac;

        return new self($cents);
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function add(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function subtract(self $other): self
    {
        if ($other->cents > $this->cents) {
            throw BusinessRuleViolation::onField('amount', 'El resultado en USD no puede ser negativo.');
        }

        return new self($this->cents - $other->cents);
    }

    public function format(): string
    {
        $whole = intdiv($this->cents, 100);
        $fraction = str_pad((string) ($this->cents % 100), 2, '0', STR_PAD_LEFT);

        return number_format($whole, 0, ',', '.').','.$fraction;
    }
}

