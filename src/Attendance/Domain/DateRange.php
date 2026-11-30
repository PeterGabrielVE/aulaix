<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Inclusive calendar date range for post-hoc justification across days
 * (SPEC-018 ASI-R03.3: from <= to, maximum 31 inclusive days).
 */
final readonly class DateRange
{
    public const int MAX_DAYS = 31;

    private function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
    ) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function of(DateTimeImmutable $from, DateTimeImmutable $to): self
    {
        $start = new DateTimeImmutable($from->format('Y-m-d'));
        $end = new DateTimeImmutable($to->format('Y-m-d'));

        if ($end < $start) {
            throw BusinessRuleViolation::onField('to', 'La fecha final debe ser igual o posterior a la fecha inicial.');
        }

        $days = (int) $start->diff($end)->days + 1;

        if ($days > self::MAX_DAYS) {
            throw BusinessRuleViolation::onField('to', 'El rango de justificación no puede superar los 31 días.');
        }

        return new self($start, $end);
    }

    public function days(): int
    {
        return (int) $this->from->diff($this->to)->days + 1;
    }

    public function contains(DateTimeImmutable $date): bool
    {
        $day = $date->format('Y-m-d');

        return $day >= $this->from->format('Y-m-d') && $day <= $this->to->format('Y-m-d');
    }

    public function fromDate(): string
    {
        return $this->from->format('Y-m-d');
    }

    public function toDate(): string
    {
        return $this->to->format('Y-m-d');
    }
}
