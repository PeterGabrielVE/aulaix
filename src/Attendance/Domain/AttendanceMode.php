<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Attendance tracking mode derived from the section's education level
 * (SPEC-018 ASI-R01.1, R01.2): daily per section in Inicial and Primaria;
 * per section and curriculum subject in Media General.
 */
enum AttendanceMode: string
{
    case Daily = 'daily';
    case BySubject = 'by_subject';

    /**
     * @throws BusinessRuleViolation
     */
    public static function forLevel(string $level): self
    {
        return match ($level) {
            'inicial', 'primaria' => self::Daily,
            'media_general' => self::BySubject,
            default => throw BusinessRuleViolation::onField('section_id', 'El nivel educativo de la sección no soporta pase de lista.'),
        };
    }

    public function requiresSubject(): bool
    {
        return $this === self::BySubject;
    }
}
