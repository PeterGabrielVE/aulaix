<?php

declare(strict_types=1);

namespace AulaX\Evaluation\Application\Progress;

use AulaX\Evaluation\Application\Port\EnrollmentFacts;
use AulaX\Evaluation\Application\Port\StudentProgressReadPort;
use AulaX\Evaluation\Application\Port\TeachingFacts;
use AulaX\Evaluation\Application\StudentPendings\StudentPendingsQuery;
use AulaX\Evaluation\Domain\EnrollmentPeriod;
use AulaX\Evaluation\Domain\FinalAfterRevision;
use AulaX\Evaluation\Domain\FinalScore;
use AulaX\Evaluation\Domain\GradeChange;
use AulaX\Evaluation\Domain\MarkKind;
use AulaX\Evaluation\Domain\ScoredActivity;
use AulaX\Evaluation\Domain\StudentMarksRepository;
use AulaX\Evaluation\Domain\TermResult;
use AulaX\Evaluation\Domain\TermScore;

/**
 * Public Application read query for SPEC-020 GuardianPortal (A-06, POR-R02,
 * POR-NF02): loads full student progress in Inicial, Primaria or Media General
 * (including individual term activities, revisions and pending subjects) with
 * bounded bulk SQL queries (no N+1 per subject).
 */
final readonly class StudentAcademicProgressQuery
{
    public function __construct(
        private StudentProgressReadPort $progress,
        private StudentMarksRepository $marks,
        private TeachingFacts $teaching,
        private EnrollmentFacts $enrollments,
        private StudentPendingsQuery $pendings,
    ) {}

    public function __invoke(int $studentId, int $schoolYearId, int $sectionId): ?AcademicProgressView
    {
        $section = $this->teaching->section($schoolYearId, $sectionId);

        if ($section === null) {
            return null;
        }

        if ($section->level === 'media_general') {
            return $this->mediaGeneral($studentId, $schoolYearId, $section->grade);
        }

        if ($section->level === MarkKind::Literal->level()) {
            return $this->primaria($studentId, $schoolYearId);
        }

        return $this->inicial($studentId, $schoolYearId);
    }

    private function mediaGeneral(int $studentId, int $schoolYearId, string $grade): AcademicProgressView
    {
        $curriculum = $this->teaching->curriculum($schoolYearId, $grade);
        $subjectNames = $this->teaching->subjectNames('media_general');
        $allPeriods = $this->enrollments->periods($schoolYearId, [$studentId])[$studentId] ?? [];
        $gradePeriods = array_values(array_filter(
            $allPeriods,
            fn (EnrollmentPeriod $period) => $period->grade === $grade,
        ));

        $sectionIds = array_values(array_unique(array_map(
            fn (EnrollmentPeriod $period) => $period->sectionId,
            $gradePeriods,
        )));

        $activitiesBySubject = $this->progress->activitiesForSections($schoolYearId, $sectionIds);
        $allActivityIds = [];

        foreach ($activitiesBySubject as $byTerm) {
            foreach ($byTerm as $list) {
                foreach ($list as $item) {
                    $allActivityIds[] = $item['activityId'];
                }
            }
        }

        $marksByActivity = $this->progress->marksForStudent($studentId, $allActivityIds);
        $revisionsBySubject = $this->progress->sectionRevisionsForStudent($schoolYearId, $studentId);

        $subjects = [];

        foreach ($curriculum as $subjectId) {
            $termViews = [];
            $termResults = [];

            for ($term = 1; $term <= 3; $term++) {
                $activities = $activitiesBySubject[$subjectId][$term] ?? [];
                $scored = [];
                $activityRows = [];

                foreach ($activities as $activity) {
                    $applies = EnrollmentPeriod::applies($gradePeriods, $activity['sectionId'], $activity['date']);
                    $mark = $marksByActivity[$activity['activityId']] ?? null;
                    $scored[] = new ScoredActivity($activity['weight'], $applies, $mark);

                    if (! $applies) {
                        $activityRows[] = [
                            'name' => $activity['name'],
                            'date' => $activity['date']->format('Y-m-d'),
                            'weight' => round($activity['weight']->hundredths / 100, 2),
                            'display' => 'NA',
                        ];
                    } elseif ($mark !== null) {
                        $activityRows[] = [
                            'name' => $activity['name'],
                            'date' => $activity['date']->format('Y-m-d'),
                            'weight' => round($activity['weight']->hundredths / 100, 2),
                            'display' => GradeChange::display($mark) ?? '—',
                        ];
                    }
                }

                $termResult = $activities === [] ? TermResult::incomplete() : TermScore::of($scored);
                $termResults[$term] = $termResult;

                $termViews[$term] = [
                    'term' => $term,
                    'average' => $activities === [] ? null : self::formatTerm($termResult, $activityRows !== []),
                    'activities' => $activityRows,
                ];
            }

            $final = FinalScore::of([$termResults[1], $termResults[2], $termResults[3]]);
            $revisionMark = $revisionsBySubject[$subjectId] ?? null;
            $afterRevision = FinalAfterRevision::of($final, $revisionMark);
            $failed = $afterRevision->failed() || $afterRevision->state === FinalAfterRevision::NEEDS_REVISION;

            $subjects[] = [
                'subjectId' => $subjectId,
                'subjectName' => $subjectNames[$subjectId] ?? "Materia #{$subjectId}",
                'terms' => $termViews,
                'finalScore' => self::formatFinal($final),
                'revision' => GradeChange::display($revisionMark),
                'finalAfterRevision' => $afterRevision->score !== null ? (string) $afterRevision->score : self::formatFinal($final),
                'failed' => $failed,
            ];
        }

        return new AcademicProgressView(
            studentId: $studentId,
            schoolYearId: $schoolYearId,
            level: 'media_general',
            mediaSubjects: $subjects,
            pendings: ($this->pendings)($studentId),
        );
    }

    private function primaria(int $studentId, int $schoolYearId): AcademicProgressView
    {
        $studentMarks = $this->marks->forStudents($schoolYearId, [$studentId])[$studentId] ?? null;
        $primary = [];

        foreach (['1', '2', '3', 'final'] as $period) {
            $mark = $studentMarks?->markOf($period, MarkKind::Literal);

            if ($mark !== null) {
                $primary[$period] = [
                    'literal' => $mark->literal?->value,
                    'description' => $mark->description,
                    'incomplete' => $mark->incomplete,
                ];
            }
        }

        return new AcademicProgressView(
            studentId: $studentId,
            schoolYearId: $schoolYearId,
            level: MarkKind::Literal->level(),
            primaryMarks: $primary,
        );
    }

    private function inicial(int $studentId, int $schoolYearId): AcademicProgressView
    {
        $studentMarks = $this->marks->forStudents($schoolYearId, [$studentId])[$studentId] ?? null;
        $reports = [];

        foreach (['1', '2', '3'] as $period) {
            $mark = $studentMarks?->markOf($period, MarkKind::Report);

            if ($mark !== null) {
                $reports[$period] = [
                    'description' => $mark->description,
                    'incomplete' => $mark->incomplete,
                ];
            }
        }

        return new AcademicProgressView(
            studentId: $studentId,
            schoolYearId: $schoolYearId,
            level: MarkKind::Report->level(),
            initialReports: $reports,
        );
    }

    private static function formatTerm(TermResult $result, bool $hasRecordedActivities): ?string
    {
        return match ($result->state) {
            'scored' => (string) $result->score,
            'not_applicable' => 'NA',
            default => $hasRecordedActivities ? 'En curso' : null,
        };
    }

    private static function formatFinal(FinalScore $final): ?string
    {
        return match ($final->state) {
            'scored' => (string) $final->score,
            'not_applicable' => 'NA',
            default => null,
        };
    }
}
