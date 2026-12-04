<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Notification categories stored in the institution inbox (SPEC-019 NOT-R01.5).
 */
enum NotificationCategory: string
{
    case Calendar = 'calendar';
    case Attendance = 'attendance';
    case ReportCard = 'report_card';
    case Summons = 'summons';
    case Announcement = 'announcement';
    case Billing = 'billing';

    /**
     * @throws BusinessRuleViolation
     */
    public static function fromInput(string $value): self
    {
        return self::tryFrom(trim($value))
            ?? throw BusinessRuleViolation::onField('category', 'La categoría de notificación no es válida.');
    }

    public function label(): string
    {
        return match ($this) {
            self::Calendar => 'Calendario',
            self::Attendance => 'Asistencia',
            self::ReportCard => 'Boleta',
            self::Summons => 'Citación',
            self::Announcement => 'Comunicado',
            self::Billing => 'Pagos',
        };
    }
}
