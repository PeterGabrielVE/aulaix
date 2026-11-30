<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure;

use AulaX\Attendance\Application\Port\RosterFacts;
use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;

/**
 * Reads date-scoped section rosters and student placements from
 * Enrollment\Application (A-06).
 */
final readonly class EnrollmentAttendanceFacts implements RosterFacts
{
    public function __construct(private SectionEnrollmentsOnDateQuery $enrollments) {}

    public function eligibleStudentIdsOnDate(int $schoolYearId, int $sectionId, string $date): array
    {
        return $this->enrollments->studentIdsOnDate($schoolYearId, $sectionId, $date);
    }

    public function studentIdsInSection(int $schoolYearId, int $sectionId, bool $includeEnded = false): array
    {
        return $this->enrollments->studentIdsInSection($schoolYearId, $sectionId, $includeEnded);
    }

    public function studentPlacementsInYear(int $schoolYearId, int $studentId): array
    {
        return $this->enrollments->studentPlacementsInYear($schoolYearId, $studentId);
    }

    public function enrolledYearIdsOf(int $studentId): array
    {
        return $this->enrollments->enrolledYearIdsOf($studentId);
    }
}
