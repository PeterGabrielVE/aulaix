<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

/**
 * Public cross-module attendance summary DTO for a student in a school year
 * (SPEC-018 ASI-R06.3, R07.1 – R07.3; consumed by Documents and future Portal).
 */
final readonly class StudentAttendanceSummaryView
{
    /**
     * @param  array<int, TermAttendanceSummaryView>  $terms  Keyed by term 1..3.
     */
    public function __construct(
        public int $studentId,
        public int $schoolYearId,
        public array $terms,
        public TermAttendanceSummaryView $annual,
    ) {}

    public function hasRecords(): bool
    {
        return $this->annual->totalSessions > 0;
    }

    public function forTerm(int $term): ?TermAttendanceSummaryView
    {
        return $this->terms[$term] ?? null;
    }
}
