<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

enum ChargeStatus: string
{
    case Pending = 'pending';
    case Partial = 'partial';
    case Paid = 'paid';
    case Waived = 'waived';
    case Voided = 'voided';

    public function isCollectible(): bool
    {
        return $this === self::Pending || $this === self::Partial;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Partial => 'Parcial',
            self::Paid => 'Pagado',
            self::Waived => 'Exonerado',
            self::Voided => 'Anulado',
        };
    }
}

