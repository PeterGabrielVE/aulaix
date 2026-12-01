<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure;

use AulaX\Attendance\Application\Summary\StudentAttendanceSummaryQuery;
use AulaX\Notifications\Application\Port\AttendanceRiskFacts;

final readonly class SchoolAttendanceRiskFacts implements AttendanceRiskFacts
{
    public function __construct(private StudentAttendanceSummaryQuery $summaries) {}

    public function studentsAtRisk(int $schoolYearId, int $term, array $studentIds): array
    {
        $views = $this->summaries->forStudents($studentIds, $schoolYearId);
        $atRisk = [];

        foreach ($views as $studentId => $summary) {
            $termSummary = $summary->forTerm($term);
            $termAtRisk = $termSummary !== null && $termSummary->atRisk;
            $annualAtRisk = $summary->annual->atRisk;

            if ($termAtRisk || $annualAtRisk) {
                $atRisk[$studentId] = [
                    'termPercentage' => $termSummary?->effectivePercentage,
                    'annualPercentage' => $summary->annual->effectivePercentage,
                ];
            }
        }

        return $atRisk;
    }
}
