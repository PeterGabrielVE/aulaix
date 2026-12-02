<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

final readonly class StudentAttendancePortalView
{
    /**
     * @param  array<int, TermAttendanceSummaryView>  $terms  Keyed by term (1..3).
     * @param  list<SubjectAttendanceSummaryView>  $bySubject  Populated for Media General.
     * @param  list<array{
     *     occurredOn: string,
     *     term: int,
     *     status: string,
     *     statusLabel: string,
     *     subjectName: ?string,
     *     note: ?string
     * }>  $recentIncidents  Chronological (newest first) non-present records (absent, late, justified).
     */
    public function __construct(
        public int $studentId,
        public int $schoolYearId,
        public array $terms,
        public TermAttendanceSummaryView $annual,
        public array $bySubject,
        public bool $atRisk,
        public array $recentIncidents,
    ) {}
}
