<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\Port;

/**
 * Read port over Enrollment, AcademicCalendar and AcademicStructure Application
 * layers (ADR 0009, A-06).
 */
interface EnrollmentHistoryPort
{
    public function activeSchoolYearId(): ?int;

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{
     *     sectionId: int,
     *     gradeCode: string,
     *     gradeName: string,
     *     level: string,
     *     letter: string,
     *     sectionLabel: string
     * }>
     */
    public function currentPlacementsForStudents(int $schoolYearId, array $studentIds): array;

    /**
     * All school years where $studentId has at least one non-annulled enrollment.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     status: string,
     *     startsOn: string,
     *     termStatuses: array<int, string>
     * }>
     */
    public function enrolledYearsOf(int $studentId): array;

    /**
     * @return ?array{
     *     sectionId: int,
     *     gradeCode: string,
     *     gradeName: string,
     *     level: string,
     *     letter: string,
     *     sectionLabel: string
     * }
     */
    public function placementInYear(int $schoolYearId, int $studentId): ?array;
}
