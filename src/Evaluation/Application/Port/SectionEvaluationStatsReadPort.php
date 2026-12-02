<?php

declare(strict_types=1);

namespace AulaX\Evaluation\Application\Port;

/**
 * Anonymous aggregate section evaluation metrics port for SPEC-021 (F2-14,
 * AIA-R06.1, A-08). Never returns student names or IDs.
 */
interface SectionEvaluationStatsReadPort
{
    /**
     * @param  list<int>  $studentIds
     * @return array{
     *     evaluatedCount: int,
     *     averageScore: ?float,
     *     failingCount: int,
     *     bySubject: list<array{subjectId: int, evaluated: int, failed: int}>
     * }
     */
    public function mediaGeneralStats(int $schoolYearId, int $sectionId, array $studentIds, ?int $term): array;

    /**
     * @param  list<int>  $studentIds
     * @return array{evaluatedCount: int, literalDistribution: array<string, int>}
     */
    public function primaryStats(int $schoolYearId, array $studentIds, ?int $term): array;

    /**
     * @param  list<int>  $studentIds
     */
    public function initialReportCount(int $schoolYearId, array $studentIds, ?int $term): int;
}
