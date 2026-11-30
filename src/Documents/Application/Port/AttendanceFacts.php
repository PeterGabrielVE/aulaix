<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\Port;

/**
 * Optional read-only attendance facts port for report cards
 * (constitution A-06, SPEC-018 ASI-R07.1 – R07.3).
 *
 * @phpstan-type AttendanceCounts array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}
 * @phpstan-type StudentAttendanceReportData array{terms: array<int, AttendanceCounts>, annual: AttendanceCounts}
 */
interface AttendanceFacts
{
    /**
     * Batch lookup of term & annual attendance summaries for one or more
     * students in a school year (single aggregated query for section batches).
     *
     * @param  list<int>  $studentIds
     * @return array<int, StudentAttendanceReportData>
     */
    public function summariesForStudents(int $schoolYearId, array $studentIds): array;
}
