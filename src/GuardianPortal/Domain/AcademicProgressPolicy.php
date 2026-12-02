<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Domain;

/**
 * Pure domain policy governing how open vs. closed term evaluations are
 * presented to guardians (SPEC-020 POR-R02.1 – R02.4, R02.6; ADR 0009):
 *  - open terms show already-recorded activities explicitly flagged as «en curso»;
 *  - annual/final results are withheld until the year or all 3 terms are closed;
 *  - subjects/terms without evaluations report hasEvaluations=false instead of false zeros.
 */
final readonly class AcademicProgressPolicy
{
    /**
     * @param  array<int, string>  $termStatuses  Term number (1..3) => open|closed|pending
     */
    public function isTermInProgress(int $term, array $termStatuses): bool
    {
        return ($termStatuses[$term] ?? 'pending') === 'open';
    }

    /**
     * @param  array<int, string>  $termStatuses
     */
    public function canShowFinalResult(string $yearStatus, array $termStatuses): bool
    {
        if ($yearStatus === 'closed') {
            return true;
        }

        return ($termStatuses[1] ?? null) === 'closed'
            && ($termStatuses[2] ?? null) === 'closed'
            && ($termStatuses[3] ?? null) === 'closed';
    }

    /**
     * @param  list<array{
     *     subjectId: int,
     *     subjectName: string,
     *     terms: array<int, array{
     *         term: int,
     *         average: ?string,
     *         activities: list<array{name: string, date: ?string, weight: float, display: string}>
     *     }>,
     *     finalScore: ?string,
     *     revision: ?string,
     *     finalAfterRevision: ?string,
     *     failed: bool
     * }>  $subjects
     * @param  array<int, string>  $termStatuses
     * @return list<array{
     *     subjectId: int,
     *     subjectName: string,
     *     terms: array<int, array{
     *         term: int,
     *         status: string,
     *         inProgress: bool,
     *         hasEvaluations: bool,
     *         average: ?string,
     *         activities: list<array{name: string, date: ?string, weight: float, display: string}>
     *     }>,
     *     finalScore: ?string,
     *     revision: ?string,
     *     finalAfterRevision: ?string,
     *     failed: bool
     * }>
     */
    public function applyToMediaSubjects(array $subjects, string $yearStatus, array $termStatuses): array
    {
        $showFinal = $this->canShowFinalResult($yearStatus, $termStatuses);
        $shaped = [];

        foreach ($subjects as $subject) {
            $terms = [];

            for ($term = 1; $term <= 3; $term++) {
                $rawTerm = $subject['terms'][$term] ?? ['term' => $term, 'average' => null, 'activities' => []];
                $status = $termStatuses[$term] ?? 'pending';
                $activities = $rawTerm['activities'];
                $hasEvaluations = $activities !== [] || ($rawTerm['average'] !== null && $rawTerm['average'] !== '');

                $terms[$term] = [
                    'term' => $term,
                    'status' => $status,
                    'inProgress' => $status === 'open',
                    'hasEvaluations' => $hasEvaluations,
                    'average' => $hasEvaluations ? $rawTerm['average'] : null,
                    'activities' => $activities,
                ];
            }

            $shaped[] = [
                'subjectId' => $subject['subjectId'],
                'subjectName' => $subject['subjectName'],
                'terms' => $terms,
                'finalScore' => $showFinal ? $subject['finalScore'] : null,
                'revision' => $showFinal ? $subject['revision'] : null,
                'finalAfterRevision' => $showFinal ? $subject['finalAfterRevision'] : null,
                'failed' => $showFinal && $subject['failed'],
            ];
        }

        return $shaped;
    }

    /**
     * @param  array<string, array{literal: ?string, description: ?string, incomplete: bool}>  $marks
     * @param  array<int, string>  $termStatuses
     * @return array{
     *     terms: array<int, array{term: int, status: string, inProgress: bool, hasEvaluations: bool, literal: ?string, description: ?string, incomplete: bool}>,
     *     final: ?array{literal: ?string, description: ?string, incomplete: bool}
     * }
     */
    public function applyToPrimaryMarks(array $marks, string $yearStatus, array $termStatuses): array
    {
        $terms = [];

        for ($term = 1; $term <= 3; $term++) {
            $raw = $marks[(string) $term] ?? null;
            $status = $termStatuses[$term] ?? 'pending';
            $hasEvaluation = $raw !== null && ($raw['literal'] !== null || ($raw['description'] !== null && trim($raw['description']) !== ''));

            $terms[$term] = [
                'term' => $term,
                'status' => $status,
                'inProgress' => $status === 'open',
                'hasEvaluations' => $hasEvaluation,
                'literal' => $hasEvaluation ? $raw['literal'] : null,
                'description' => $hasEvaluation ? $raw['description'] : null,
                'incomplete' => $raw['incomplete'] ?? false,
            ];
        }

        $final = $this->canShowFinalResult($yearStatus, $termStatuses)
            ? ($marks['final'] ?? null)
            : null;

        return [
            'terms' => $terms,
            'final' => $final,
        ];
    }

    /**
     * @param  array<string, array{description: ?string, incomplete: bool}>  $reports
     * @param  array<int, string>  $termStatuses
     * @return array<int, array{term: int, status: string, inProgress: bool, hasEvaluations: bool, description: ?string, incomplete: bool}>
     */
    public function applyToInitialReports(array $reports, array $termStatuses): array
    {
        $terms = [];

        for ($term = 1; $term <= 3; $term++) {
            $raw = $reports[(string) $term] ?? null;
            $status = $termStatuses[$term] ?? 'pending';
            $hasReport = $raw !== null && $raw['description'] !== null && trim($raw['description']) !== '';

            $terms[$term] = [
                'term' => $term,
                'status' => $status,
                'inProgress' => $status === 'open',
                'hasEvaluations' => $hasReport,
                'description' => $hasReport ? $raw['description'] : null,
                'incomplete' => $raw['incomplete'] ?? false,
            ];
        }

        return $terms;
    }
}
