<?php

declare(strict_types=1);

namespace AulaX\Evaluation\Infrastructure\Persistence;

use AulaX\Evaluation\Application\Port\StudentProgressReadPort;
use AulaX\Evaluation\Domain\GradeMark;
use AulaX\Evaluation\Domain\Score;
use AulaX\Evaluation\Domain\Weight;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads a student's Media General activities, marks and revisions in 3 bulk
 * SQL queries under PostgreSQL RLS (no N+1 per subject, SPEC-020 POR-NF02).
 */
final readonly class EloquentStudentProgressReadPort implements StudentProgressReadPort
{
    public function activitiesForSections(int $schoolYearId, array $sectionIds): array
    {
        $ids = array_values(array_unique(array_filter($sectionIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $rows = DB::table('evaluation_plans as p')
            ->join('evaluation_activities as a', 'a.plan_id', '=', 'p.id')
            ->where('p.school_year_id', $schoolYearId)
            ->whereIn('p.section_id', $ids)
            ->whereNull('p.pending_group_id')
            ->orderBy('p.subject_id')
            ->orderBy('p.term')
            ->orderBy('a.position')
            ->orderBy('a.id')
            ->get([
                'p.subject_id',
                'p.term',
                'p.section_id',
                'a.id as activity_id',
                'a.name',
                'a.date',
                'a.weight',
            ]);

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row->subject_id][(int) $row->term][] = [
                'activityId' => (int) $row->activity_id,
                'sectionId' => (int) $row->section_id,
                'name' => (string) $row->name,
                'date' => new DateTimeImmutable((string) $row->date),
                'weight' => Weight::fromHundredths((int) $row->weight),
            ];
        }

        return $grouped;
    }

    public function marksForStudent(int $studentId, array $activityIds): array
    {
        $ids = array_values(array_unique(array_filter($activityIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $marks = [];

        foreach (DB::table('activity_grades')->where('student_id', $studentId)->whereIn('activity_id', $ids)->get() as $row) {
            $marks[(int) $row->activity_id] = $row->not_presented
                ? GradeMark::notPresented()
                : GradeMark::score(Score::fromHundredths((int) $row->score));
        }

        return $marks;
    }

    public function sectionRevisionsForStudent(int $schoolYearId, int $studentId): array
    {
        $revisions = [];

        $rows = DB::table('grade_revisions')
            ->where('school_year_id', $schoolYearId)
            ->where('student_id', $studentId)
            ->whereNotNull('section_id')
            ->get();

        foreach ($rows as $row) {
            $revisions[(int) $row->subject_id] = $row->not_presented
                ? GradeMark::notPresented()
                : GradeMark::score(Score::fromHundredths((int) $row->score));
        }

        return $revisions;
    }
}
