<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Fixed-scale integer exchange rate (VES per 1 USD, scaled by 10 000 = 4 exact decimals).
 * Guarantees zero floating-point drift in VES -> USD conversions (ADR 0019, PAG-NF01).
 */
final readonly class ExchangeRate
{
    public const int SCALE = 10_000;

    public function __construct(
        public int $scaled,
    ) {
        if ($scaled <= 0) {
            throw BusinessRuleViolation::onField('exchange_rate', 'La tasa de cambio debe ser mayor que cero.');
        }
    }

    public static function fromScaled(int $scaled): self
    {
        return new self($scaled);
    }

    /**
     * Parses a decimal string with up to 4 decimals (e.g. "46.25" or "46,2515").
     */
    public static function fromDecimalString(string $raw, string $field = 'exchange_rate'): self
    {
        $normalized = str_replace(',', '.', trim($raw));

        if (! preg_match('/^\d+(?:\.(\d{1,4}))?$/', $normalized)) {
            throw BusinessRuleViolation::onField($field, 'Indica una tasa de cambio válida (hasta 4 decimales).');
        }

        [$whole, $frac] = array_pad(explode('.', $normalized, 2), 2, '');
        $frac = str_pad($frac, 4, '0', STR_PAD_RIGHT);
        $scaled = ((int) $whole * self::SCALE) + (int) $frac;

        return new self($scaled);
    }

    /**
     * Converts integer VES cents into exact integer USD cents using deterministic half-up rounding.
     *
     * Formula: round_half_up((vesCents * 10_000) / rateScaled)
     *        = floor((vesCents * 10_000 + floor(rateScaled / 2)) / rateScaled)
     */
    public function toUsd(MoneyVes $ves): MoneyUsd
    {
        if ($ves->cents === 0) {
            return MoneyUsd::zero();
        }

        $half = intdiv($this->scaled, 2);

        if ($ves->cents <= intdiv(PHP_INT_MAX - $half, self::SCALE)) {
            $usdCents = intdiv(($ves->cents * self::SCALE) + $half, $this->scaled);

            return MoneyUsd::fromCents($usdCents);
        }

        // Exact fallback without float when vesCents * SCALE would overflow 64-bit int.
        $quotient = intdiv($ves->cents, $this->scaled);
        $remainder = $ves->cents % $this->scaled;
        $usdCents = ($quotient * self::SCALE) + intdiv(($remainder * self::SCALE) + $half, $this->scaled);

        return MoneyUsd::fromCents($usdCents);
    }

    public function format(): string
    {
        $whole = intdiv($this->scaled, self::SCALE);
        $fraction = str_pad((string) ($this->scaled % self::SCALE), 4, '0', STR_PAD_LEFT);

        return number_format($whole, 0, ',', '.').','.$fraction;
    }

    public function decimalInputString(): string
    {
        $whole = intdiv($this->scaled, self::SCALE);
        $fraction = str_pad((string) ($this->scaled % self::SCALE), 4, '0', STR_PAD_LEFT);

        return "{$whole}.{$fraction}";
    }
}

