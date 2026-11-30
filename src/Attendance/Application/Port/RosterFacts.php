<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

/**
 * Read port over Enrollment\Application (A-06).
 */
interface RosterFacts
{
    /**
     * @return list<int> Student IDs with non-annulled enrollment in the section on $date.
     */
    public function eligibleStudentIdsOnDate(int $schoolYearId, int $sectionId, string $date): array;

    /**
     * @return list<int> Student IDs enrolled in the section (current, or including ended for closed years).
     */
    public function studentIdsInSection(int $schoolYearId, int $sectionId, bool $includeEnded = false): array;

    /**
     * @return list<array{
     *     sectionId: int,
     *     gradeCode: string,
     *     level: string,
     *     startsOn: string,
     *     endsOn: ?string,
     *     isCurrent: bool
     * }>
     */
    public function studentPlacementsInYear(int $schoolYearId, int $studentId): array;

    /**
     * @return list<int> Distinct school year IDs where the student has a non-annulled enrollment.
     */
    public function enrolledYearIdsOf(int $studentId): array;
}
