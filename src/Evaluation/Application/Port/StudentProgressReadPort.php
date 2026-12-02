<?php

declare(strict_types=1);

namespace AulaX\Evaluation\Application\Port;

use AulaX\Evaluation\Domain\GradeMark;
use AulaX\Evaluation\Domain\Weight;
use DateTimeImmutable;

/**
 * Bulk CQRS read port for a single student's Media General evaluation data
 * across all curriculum subjects of a school year in 3 bounded SQL queries
 * (constitution A-08, SPEC-020 POR-NF02).
 */
interface StudentProgressReadPort
{
    /**
     * All non-pending evaluation activities of $schoolYearId across the
     * sections $sectionIds, grouped by subjectId and term (1..3).
     *
     * @param  list<int>  $sectionIds
     * @return array<int, array<int, list<array{
     *     activityId: int,
     *     sectionId: int,
     *     name: string,
     *     date: DateTimeImmutable,
     *     weight: Weight
     * }>>>
     */
    public function activitiesForSections(int $schoolYearId, array $sectionIds): array;

    /**
     * Marks recorded for $studentId across $activityIds.
     *
     * @param  list<int>  $activityIds
     * @return array<int, GradeMark> activityId => GradeMark
     */
    public function marksForStudent(int $studentId, array $activityIds): array;

    /**
     * Section-level revision marks recorded for $studentId in $schoolYearId.
     *
     * @return array<int, GradeMark> subjectId => GradeMark
     */
    public function sectionRevisionsForStudent(int $schoolYearId, int $studentId): array;
}
