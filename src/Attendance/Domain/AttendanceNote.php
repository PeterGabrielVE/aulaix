<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Plain-text note or justification reason attached to an attendance entry
 * (SPEC-018 ASI-R02.2: optional 0-300 chars for present/absent/late, required
 * 1-300 chars for justified).
 */
final readonly class AttendanceNote
{
    public const int MAX_LENGTH = 300;

    private function __construct(public ?string $value) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function optional(?string $raw, string $field = 'entries'): self
    {
        if ($raw === null) {
            return new self(null);
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            return new self(null);
        }

        if (mb_strlen($trimmed) > self::MAX_LENGTH) {
            throw BusinessRuleViolation::onField($field, 'La observación no puede superar los 300 caracteres.');
        }

        return new self($trimmed);
    }

    /**
     * @throws BusinessRuleViolation
     */
    public static function required(?string $raw, string $field = 'reason'): self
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

    public static function reconstitute(?string $value): self
    {
        return new self($value);
    }

    public function isEmpty(): bool
    {
        return $this->value === null || $this->value === '';
    }
}
