<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * The four attendance states recorded for a student in a session (SPEC-018 ASI-R02.1).
 */
enum AttendanceStatus: string
{
    case Present = 'present';
    case Absent = 'absent';
    case Late = 'late';
    case Justified = 'justified';

    /**
     * @throws BusinessRuleViolation
     */
    public static function fromInput(string $value, string $field = 'entries'): self
    {
        return self::tryFrom(trim($value))
            ?? throw BusinessRuleViolation::onField($field, 'El estado de asistencia indicado no es válido.');
    }

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Presente',
            self::Absent => 'Ausente',
            self::Late => 'Tardanza',
            self::Justified => 'Justificada',
        };
    }

    /**
     * Effective attendance counts present, late and justified entries; only
     * unjustified absences reduce the 75 % threshold (ASI-R05.2).
     */
    public function countsAsEffective(): bool
    {
        return $this !== self::Absent;
    }
}
