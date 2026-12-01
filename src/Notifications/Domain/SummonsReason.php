<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Reason categories for guardian summons (SPEC-019 NOT-R04.1).
 */
enum SummonsReason: string
{
    case Academic = 'academic';
    case Attendance = 'attendance';
    case Conduct = 'conduct';
    case Administrative = 'administrative';
    case Other = 'other';

    /**
     * @throws BusinessRuleViolation
     */
    public static function fromInput(string $value): self
    {
        return self::tryFrom(trim($value))
            ?? throw BusinessRuleViolation::onField('reason_category', 'El motivo de la citación no es válido.');
    }

    public function label(): string
    {
        return match ($this) {
            self::Academic => 'Académico',
            self::Attendance => 'Asistencia',
            self::Conduct => 'Conducta',
            self::Administrative => 'Administrativo',
            self::Other => 'Otro',
        };
    }
}
