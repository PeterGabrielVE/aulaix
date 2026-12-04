<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

enum PaymentStatus: string
{
    case PendingVerification = 'pending_verification';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::PendingVerification => 'Pendiente de verificación',
            self::Approved => 'Aprobado',
            self::Rejected => 'Rechazado',
            self::Voided => 'Anulado',
        };
    }
}

