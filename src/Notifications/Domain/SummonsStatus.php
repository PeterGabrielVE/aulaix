<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Lifecycle states of a formal guardian summons (SPEC-019 NOT-R04, R05).
 */
enum SummonsStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Attended = 'attended';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';

    /**
     * @throws BusinessRuleViolation
     */
    public static function fromOutcomeInput(string $value): self
    {
        return match (trim($value)) {
            'attended' => self::Attended,
            'no_show' => self::NoShow,
            default => throw BusinessRuleViolation::onField('outcome', 'El resultado de cierre debe ser «asistió» o «no asistió».'),
        };
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Attended, self::NoShow, self::Cancelled => true,
            self::Pending, self::Confirmed => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Confirmed => 'Confirmada',
            self::Attended => 'Asistió',
            self::NoShow => 'No asistió',
            self::Cancelled => 'Cancelada',
        };
    }
}
