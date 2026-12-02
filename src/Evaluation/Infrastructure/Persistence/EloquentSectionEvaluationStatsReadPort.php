<?php

declare(strict_types=1);

namespace AulaX\Evaluation\Infrastructure\Persistence;

use AulaX\Evaluation\Application\Port\SectionEvaluationStatsReadPort;
use Illuminate\Support\Facades\DB;

/**
 * Anonymous PostgreSQL aggregation queries over evaluation tables under RLS
 * (SPEC-021 AIA-R06.1, A-08). Never exposes student identities.
 */
final readonly class EloquentSectionEvaluationStatsReadPort implements SectionEvaluationStatsReadPort
{
    public function mediaGeneralStats(int $schoolYearId, int $sectionId, array $studentIds, ?int $term): array
    {
        if ($studentIds === []) {
            return ['evaluatedCount' => 0, 'averageScore' => null, 'failingCount' => 0, 'bySubject' => []];
        }

        $query = DB::table('activity_grades as g')
            ->join('evaluation_activities as a', 'a.id', '=', 'g.activity_id')
            ->join('evaluation_plans as p', 'p.id', '=', 'a.plan_id')
            ->where('p.school_year_id', $schoolYearId)
            ->where('p.section_id', $sectionId)
            ->whereNull('p.pending_group_id')
            ->whereIn('g.student_id', $studentIds);

        if ($term !== null) {
            $query->where('p.term', $term);
        }

        // Aggregate per subject on the 1..20 scale (NP counts as 100 hundredths = 1.00, EVA-R02).
        $rows = $query
            ->groupBy('p.subject_id')
            ->orderBy('p.subject_id')
            ->selectRaw('
                p.subject_id,
                COUNT(*) AS evaluated_count,
                SUM(CASE WHEN g.not_presented THEN 100 ELSE COALESCE(g.score, 0) END) AS score_sum,
                COUNT(*) FILTER (WHERE g.not_presented OR COALESCE(g.score, 0) < 1000) AS failing_count
            ')
            ->get();

        $totalEvaluated = 0;
        $totalScoreSum = 0;
        $totalFailing = 0;
        $bySubject = [];

        foreach ($rows as $row) {
            $eval = (int) $row->evaluated_count;
            $fail = (int) $row->failing_count;
            $totalEvaluated += $eval;
            $totalScoreSum += (int) $row->score_sum;
            $totalFailing += $fail;
            $bySubject[] = [
                'subjectId' => (int) $row->subject_id,
                'evaluated' => $eval,
                'failed' => $fail,
            ];
        }

        return [
            'evaluatedCount' => $totalEvaluated,
            'averageScore' => $totalEvaluated > 0 ? round(($totalScoreSum / $totalEvaluated) / 100, 2) : null,
            'failingCount' => $totalFailing,
            'bySubject' => $bySubject,
        ];
    }

    public function primaryStats(int $schoolYearId, array $studentIds, ?int $term): array
    {
        if ($studentIds === []) {
            return ['evaluatedCount' => 0, 'literalDistribution' => []];
        }

        $query = DB::table('student_marks')
            ->where('school_year_id', $schoolYearId)
            ->where('kind', 'literal')
            ->whereNotNull('literal')
            ->whereIn('student_id', $studentIds);

        if ($term !== null) {
            $query->where('period', (string) $term);
        }

        $rows = $query
            ->groupBy('literal')
            ->orderBy('literal')
            ->selectRaw('literal, COUNT(*) AS total')
            ->get();

        $distribution = [];
        $evaluated = 0;

        foreach ($rows as $row) {
            $count = (int) $row->total;
            $distribution[(string) $row->literal] = $count;
            $evaluated += $count;
        }

        return ['evaluatedCount' => $evaluated, 'literalDistribution' => $distribution];
    }

    public function initialReportCount(int $schoolYearId, array $studentIds, ?int $term): int
    {
        if ($studentIds === []) {
            return 0;
        }

        $query = DB::table('student_marks')
            ->where('school_year_id', $schoolYearId)
            ->where('kind', 'report')
            ->whereIn('student_id', $studentIds);

        if ($term !== null) {
            $query->where('period', (string) $term);
        }

        return (int) $query->count();
    }
}
