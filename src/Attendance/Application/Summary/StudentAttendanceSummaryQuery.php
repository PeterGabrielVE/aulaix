<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Domain\AttendanceSummary;

/**
 * Public Application API of Attendance for other modules (constitution A-06,
 * SPEC-018 ASI-R06.3, ASI-R07.1 – R07.3, ADR 0016): returns term and annual
 * attendance summaries for one student or a whole section batch in 1 SQL query.
 */
final readonly class StudentAttendanceSummaryQuery
{
    public function __construct(private AttendanceSummaryDirectory $directory) {}

    public function forStudent(int $studentId, int $schoolYearId): StudentAttendanceSummaryView
    {
        return $this->forStudents([$studentId], $schoolYearId)[$studentId];
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, StudentAttendanceSummaryView> Keyed by studentId.
     */
    public function forStudents(array $studentIds, int $schoolYearId): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $byStudentAndTerm = $this->directory->summariesByTermForStudents($schoolYearId, $ids);
        $views = [];

        foreach ($ids as $studentId) {
            $termMap = [];
            $annual = AttendanceSummary::empty();

            for ($term = 1; $term <= 3; $term++) {
                $summary = $byStudentAndTerm[$studentId][$term] ?? AttendanceSummary::empty();

                if ($summary->hasRecords()) {
                    $termMap[$term] = TermAttendanceSummaryView::fromDomain($term, $summary);
                    $annual = $annual->add($summary);
                }
            }

            $views[$studentId] = new StudentAttendanceSummaryView(
                studentId: $studentId,
                schoolYearId: $schoolYearId,
                terms: $termMap,
                annual: TermAttendanceSummaryView::fromDomain(null, $annual),
            );
        }

        return $views;
    }
}
