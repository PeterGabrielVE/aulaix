<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

use AulaX\Attendance\Domain\AttendanceSummary;

final readonly class SubjectAttendanceSummaryView
{
    public function __construct(
        public int $subjectId,
        public string $subjectName,
        public int $totalSessions,
        public int $present,
        public int $late,
        public int $unjustifiedAbsences,
        public int $justifiedAbsences,
        public ?float $effectivePercentage,
        public bool $atRisk,
    ) {}

    public static function fromDomain(int $subjectId, string $subjectName, AttendanceSummary $summary): self
    {
        return new self(
            subjectId: $subjectId,
            subjectName: $subjectName,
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
