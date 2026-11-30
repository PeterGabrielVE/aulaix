<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

final readonly class StudentRiskRowView
{
    /**
     * @param  list<SubjectAttendanceSummaryView>  $atRiskSubjects
     */
    public function __construct(
        public int $studentId,
        public string $fullName,
        public string $identification,
        public int $sectionId,
        public string $gradeCode,
        public string $gradeName,
        public string $level,
        public string $sectionLetter,
        public int $totalSessions,
        public int $present,
        public int $late,
        public int $unjustifiedAbsences,
        public int $justifiedAbsences,
        public ?float $effectivePercentage,
        public bool $atRisk,
        public array $atRiskSubjects = [],
    ) {}
}
