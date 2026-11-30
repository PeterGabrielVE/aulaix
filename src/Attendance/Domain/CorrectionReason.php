<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Mandatory audited reason when recording or editing attendance of a closed
 * term while the school year is still active (SPEC-018 ASI-R04.2, R04.3).
 */
final readonly class CorrectionReason
{
    public const int MAX_LENGTH = 300;

    private function __construct(public string $value) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function of(?string $raw, string $field = 'correction_reason'): self
    {
        $trimmed = $raw === null ? '' : trim($raw);

        if ($trimmed === '') {
            throw BusinessRuleViolation::onField($field, 'Indica el motivo de la corrección en un lapso cerrado.');
        }

        if (mb_strlen($trimmed) > self::MAX_LENGTH) {
            throw BusinessRuleViolation::onField($field, 'El motivo de la corrección no puede superar los 300 caracteres.');
        }

        return new self($trimmed);
    }

    public static function reconstitute(string $value): self
    {
        return new self($value);
    }
}
