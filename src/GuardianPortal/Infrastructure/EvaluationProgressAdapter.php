<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Infrastructure;

use AulaX\Evaluation\Application\Progress\StudentAcademicProgressQuery;
use AulaX\Evaluation\Application\StudentPendings\StudentPendingView;
use AulaX\GuardianPortal\Application\Port\AcademicProgressPort;

/**
 * Bridges GuardianPortal to Evaluation\Application\Progress (ADR 0009, A-06).
 */
final readonly class EvaluationProgressAdapter implements AcademicProgressPort
{
    public function __construct(private StudentAcademicProgressQuery $progress) {}

    public function progressForStudent(int $studentId, int $schoolYearId, int $sectionId): ?array
    {
        $view = ($this->progress)($studentId, $schoolYearId, $sectionId);

        if ($view === null) {
            return null;
        }

        return [
            'level' => $view->level,
            'mediaSubjects' => $view->mediaSubjects,
            'pendings' => array_map(fn (StudentPendingView $p) => [
                'subjectName' => $p->subject,
                'originGrade' => $p->originGrade,
                'originSchoolYear' => $p->originSchoolYear,
                'standing' => $p->standing,
                'score' => $p->score,
                'decidedIn' => $p->decidedIn,
            ], $view->pendings),
            'primaryMarks' => $view->primaryMarks,
            'initialReports' => $view->initialReports,
        ];
    }
}
