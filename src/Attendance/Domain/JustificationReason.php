<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Mandatory plain-text reason for post-hoc justification of an absence
 * (SPEC-018 ASI-R03.1, R03.2: 1-300 chars).
 */
final readonly class JustificationReason
{
    public const int MAX_LENGTH = 300;

    private function __construct(public string $value) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function of(?string $raw, string $field = 'reason'): self
    {
        $trimmed = $raw === null ? '' : trim($raw);

        if ($trimmed === '') {
            throw BusinessRuleViolation::onField($field, 'Indica el motivo de la justificación.');
        }

        if (mb_strlen($trimmed) > self::MAX_LENGTH) {
            throw BusinessRuleViolation::onField($field, 'El motivo de la justificación no puede superar los 300 caracteres.');
        }

        return new self($trimmed);
    }
}
