<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

enum FeeConceptType: string
{
    case Enrollment = 'inscripcion';
    case Monthly = 'mensualidad';
    case Other = 'otro';

    public static function fromInput(string $value): self
    {
        return self::tryFrom(trim($value))
            ?? throw BusinessRuleViolation::onField('type', 'Elige un tipo de concepto válido.');
    }

    public function label(): string
    {
        return match ($this) {
            self::Enrollment => 'Inscripción',
            self::Monthly => 'Mensualidad',
            self::Other => 'Otro',
        };
    }
}

