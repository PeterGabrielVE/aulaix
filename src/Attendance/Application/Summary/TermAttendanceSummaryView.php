<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

use AulaX\Attendance\Domain\AttendanceSummary;

final readonly class TermAttendanceSummaryView
{
    public function __construct(
        public ?int $term,
        public int $totalSessions,
        public int $present,
        public int $late,
        public int $unjustifiedAbsences,
        public int $justifiedAbsences,
        public ?float $effectivePercentage,
        public bool $atRisk,
    ) {}

    public static function fromDomain(?int $term, AttendanceSummary $summary): self
    {
        return new self(
            term: $term,
            totalSessions: $summary->totalSessions,
            present: $summary->present,
            late: $summary->late,
            unjustifiedAbsences: $summary->unjustifiedAbsences,
            justifiedAbsences: $summary->justifiedAbsences,
            effectivePercentage: $summary->effectivePercentage(),
            atRisk: $summary->isAtRisk(),
        );
    }
}
