<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Port;

/**
 * Attendance risk lookup port for NOT-R03.2 (reads Attendance\Application only, A-06).
 */
interface AttendanceRiskFacts
{
    /**
     * Returns student IDs (from $studentIds) currently strictly below 75.0 %
     * effective attendance in $term or in the annual aggregate, along with
     * their effective percentage for the notification text.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{termPercentage: ?float, annualPercentage: ?float}>
     */
    public function studentsAtRisk(int $schoolYearId, int $term, array $studentIds): array;
}
