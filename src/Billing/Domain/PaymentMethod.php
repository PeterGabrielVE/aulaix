<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

enum PaymentMethod: string
{
    case CashUsd = 'efectivo_usd';
    case CashVes = 'efectivo_ves';
    case BankTransfer = 'transferencia';
    case PagoMovil = 'pago_movil';
    case Zelle = 'zelle';
    case Pos = 'punto_venta';
    case Other = 'otro';

    public static function fromInput(string $value): self
    {
        return self::tryFrom(trim($value))
            ?? throw BusinessRuleViolation::onField('method', 'Elige un método de pago válido.');
    }

    public function requiresReference(): bool
    {
        return match ($this) {
            self::CashUsd, self::CashVes => false,
            default => true,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CashUsd => 'Efectivo USD',
            self::CashVes => 'Efectivo VES',
            self::BankTransfer => 'Transferencia bancaria',
            self::PagoMovil => 'Pago Móvil',
            self::Zelle => 'Zelle',
            self::Pos => 'Punto de venta',
            self::Other => 'Otro',
        };
    }
}

