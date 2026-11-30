<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use InvalidArgumentException;

/**
 * Single source of truth for effective attendance rate and 75 % LOE risk alert
 * (SPEC-018 ASI-R05.1, R05.2, R05.3; ADR 0016).
 */
final readonly class AttendanceSummary
{
    public const float RISK_THRESHOLD = 75.0;

    private function __construct(
        public int $totalSessions,
        public int $present,
        public int $late,
        public int $unjustifiedAbsences,
        public int $justifiedAbsences,
    ) {}

    public static function empty(): self
    {
        return new self(0, 0, 0, 0, 0);
    }

    public static function fromCounts(
        int $present,
        int $late,
        int $unjustifiedAbsences,
        int $justifiedAbsences,
    ): self {
        if ($present < 0 || $late < 0 || $unjustifiedAbsences < 0 || $justifiedAbsences < 0) {
            throw new InvalidArgumentException('Attendance counts cannot be negative.');
        }

        $total = $present + $late + $unjustifiedAbsences + $justifiedAbsences;

        return new self(
            totalSessions: $total,
            present: $present,
            late: $late,
            unjustifiedAbsences: $unjustifiedAbsences,
            justifiedAbsences: $justifiedAbsences,
        );
    }

    public function hasRecords(): bool
    {
        return $this->totalSessions > 0;
    }

    /**
     * Effective attendance percentage: (Present + Late + Justified) / Total * 100,
     * rounded to 1 decimal place. Returns null when no sessions exist (ASI-R05.2).
     */
    public function effectivePercentage(): ?float
    {
        if ($this->totalSessions === 0) {
            return null;
        }

        $effective = $this->present + $this->late + $this->justifiedAbsences;

        return round(($effective / $this->totalSessions) * 100, 1);
    }

    /**
     * Strictly below 75.0 % with at least one recorded session (ASI-R05.3).
     */
    public function isAtRisk(): bool
    {
        $percentage = $this->effectivePercentage();

        return $percentage !== null && $percentage < self::RISK_THRESHOLD;
    }

    public function add(self $other): self
    {
        return self::fromCounts(
            present: $this->present + $other->present,
            late: $this->late + $other->late,
            unjustifiedAbsences: $this->unjustifiedAbsences + $other->unjustifiedAbsences,
            justifiedAbsences: $this->justifiedAbsences + $other->justifiedAbsences,
        );
    }
}
