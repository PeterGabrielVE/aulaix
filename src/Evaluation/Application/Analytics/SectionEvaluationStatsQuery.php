<?php

declare(strict_types=1);

namespace AulaX\Evaluation\Application\Analytics;

use AulaX\Evaluation\Application\Port\SectionEvaluationStatsReadPort;
use AulaX\Evaluation\Application\Port\TeachingFacts;

/**
 * Public Application query returning strictly anonymous section evaluation
 * aggregates for SPEC-021 Ai (A-06, F2-14, AIA-R06.1). Never returns names or IDs.
 */
final readonly class SectionEvaluationStatsQuery
{
    public function __construct(
        private SectionEvaluationStatsReadPort $stats,
        private TeachingFacts $teaching,
    ) {}

    /**
     * @param  list<int>  $studentIds
     * @return array{
     *     evaluatedCount: int,
     *     averageScore: ?float,
     *     failingCount: int,
     *     literalDistribution: array<string, int>,
     *     subjectFailureRates: list<array{subjectName: string, evaluated: int, failed: int, failurePercent: float}>
     * }
     */
    public function __invoke(int $schoolYearId, int $sectionId, string $level, array $studentIds, ?int $term = null): array
    {
        if ($level === 'media_general') {
            $raw = $this->stats->mediaGeneralStats($schoolYearId, $sectionId, $studentIds, $term);
            $names = $this->teaching->subjectNames('media_general');

            $rates = array_map(fn (array $row) => [
                'subjectName' => $names[$row['subjectId']] ?? "Materia #{$row['subjectId']}",
                'evaluated' => $row['evaluated'],
                'failed' => $row['failed'],
                'failurePercent' => $row['evaluated'] > 0 ? round(($row['failed'] / $row['evaluated']) * 100, 1) : 0.0,
            ], $raw['bySubject']);

            usort($rates, fn (array $a, array $b) => $b['failurePercent'] <=> $a['failurePercent']);

            return [
                'evaluatedCount' => $raw['evaluatedCount'],
                'averageScore' => $raw['averageScore'],
                'failingCount' => $raw['failingCount'],
                'literalDistribution' => [],
                'subjectFailureRates' => $rates,
            ];
        }

        if ($level === 'primaria') {
            $raw = $this->stats->primaryStats($schoolYearId, $studentIds, $term);

            return [
                'evaluatedCount' => $raw['evaluatedCount'],
                'averageScore' => null,
                'failingCount' => 0,
                'literalDistribution' => $raw['literalDistribution'],
                'subjectFailureRates' => [],
            ];
        }

        return [
            'evaluatedCount' => $this->stats->initialReportCount($schoolYearId, $studentIds, $term),
            'averageScore' => null,
            'failingCount' => 0,
            'literalDistribution' => [],
            'subjectFailureRates' => [],
        ];
    }
}
