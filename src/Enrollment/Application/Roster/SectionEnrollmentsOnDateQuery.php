<?php

declare(strict_types=1);

namespace AulaX\Enrollment\Application\Roster;

use AulaX\Enrollment\Application\Port\EnrollmentList;
use AulaX\Enrollment\Domain\Enrollment;
use DateTimeImmutable;

/**
 * Cross-module query for SPEC-018 Attendance (A-06): returns students whose
 * non-annulled enrollment in a section was active on a specific calendar date
 * (ASI-R01.4, R02.4), plus a student's non-annulled enrollments across a year
 * or across years (ASI-R02.6, R03.3, R06.2).
 */
final readonly class SectionEnrollmentsOnDateQuery
{
    public function __construct(private EnrollmentList $enrollments) {}

    /**
     * Non-annulled student IDs actively enrolled in $sectionId on $date
     * (starts_on <= $date and (ends_on is null or ends_on >= $date)).
     *
     * @return list<int>
     */
    public function studentIdsOnDate(int $schoolYearId, int $sectionId, string $date): array
    {
        $target = new DateTimeImmutable($date);
        $ids = [];

        foreach ($this->enrollments->inSection($sectionId) as $enrollment) {
            if ($enrollment->schoolYearId() !== $schoolYearId || $enrollment->annulment() !== null) {
                continue;
            }

            if ($this->wasActiveOn($enrollment, $target)) {
                $ids[$enrollment->studentId()] = $enrollment->studentId();
            }
        }

        return array_values($ids);
    }

    /**
     * Current non-annulled student IDs enrolled in $sectionId (or all
     * non-annulled students of that section when viewing a closed year).
     *
     * @return list<int>
     */
    public function studentIdsInSection(int $schoolYearId, int $sectionId, bool $includeEnded = false): array
    {
        if (! $includeEnded) {
            return $this->enrollments->currentStudentsIn($schoolYearId, [$sectionId], []);
        }

        $ids = [];

        foreach ($this->enrollments->inSection($sectionId) as $enrollment) {
            if ($enrollment->schoolYearId() !== $schoolYearId || $enrollment->annulment() !== null) {
                continue;
            }

            $ids[$enrollment->studentId()] = $enrollment->studentId();
        }

        return array_values($ids);
    }

    /**
     * Non-annulled enrollments of a student in a specific school year, oldest first.
     *
     * @return list<array{
     *     sectionId: int,
     *     gradeCode: string,
     *     level: string,
     *     startsOn: string,
     *     endsOn: ?string,
     *     isCurrent: bool
     * }>
     */
    public function studentPlacementsInYear(int $schoolYearId, int $studentId): array
    {
        $placements = [];

        foreach ($this->enrollments->ofStudentsInYear($schoolYearId, [$studentId]) as $enrollment) {
            if ($enrollment->annulment() !== null) {
                continue;
            }

            $placements[] = [
                'sectionId' => $enrollment->placement()->sectionId,
                'gradeCode' => $enrollment->placement()->grade,
                'level' => $enrollment->placement()->level->value,
                'startsOn' => $enrollment->period()->startsOn->format('Y-m-d'),
                'endsOn' => $enrollment->period()->endsOn?->format('Y-m-d'),
                'isCurrent' => $enrollment->isCurrent(),
            ];
        }

        return $placements;
    }

    /**
     * Current non-annulled placement in $schoolYearId for many students in a
     * single SQL query (SPEC-020 POR-R01.1, POR-NF02).
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{sectionId: int, gradeCode: string, level: string}>
     */
    public function currentPlacementsForStudents(int $schoolYearId, array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $mapped = [];

        foreach ($this->enrollments->ofStudentsInYear($schoolYearId, $ids) as $enrollment) {
            if ($enrollment->annulment() !== null) {
                continue;
            }

            if ($enrollment->isCurrent() || ! isset($mapped[$enrollment->studentId()])) {
                $mapped[$enrollment->studentId()] = [
                    'sectionId' => $enrollment->placement()->sectionId,
                    'gradeCode' => $enrollment->placement()->grade,
                    'level' => $enrollment->placement()->level->value,
                ];
            }
        }

        return $mapped;
    }

    /**
     * Active non-annulled student placements across $sectionIds in $schoolYearId in two bulk queries (SPEC-022 PAG-NF04).
     *
     * @param  list<int>  $sectionIds
     * @return array<int, array{sectionId: int, gradeCode: string, level: string}>
     */
    public function activePlacementsInYear(int $schoolYearId, array $sectionIds): array
    {
        if ($sectionIds === []) {
            return [];
        }

        $studentIds = $this->enrollments->currentStudentsIn($schoolYearId, $sectionIds, []);

        return $this->currentPlacementsForStudents($schoolYearId, $studentIds);
    }

    /**
     * Distinct school year IDs where a student has at least one non-annulled
     * enrollment, newest first.
     *
     * @return list<int>
     */
    public function enrolledYearIdsOf(int $studentId): array
    {
        $years = [];

        foreach ($this->enrollments->historyOf($studentId) as $enrollment) {
            if ($enrollment->annulment() !== null) {
                continue;
            }

            $years[$enrollment->schoolYearId()] = $enrollment->schoolYearId();
        }

        return array_reverse(array_values($years));
    }

    private function wasActiveOn(Enrollment $enrollment, DateTimeImmutable $target): bool
    {
        if ($enrollment->period()->startsOn > $target) {
            return false;
        }

        $endsOn = $enrollment->period()->endsOn;

        return $endsOn === null || $endsOn >= $target;
    }
}
