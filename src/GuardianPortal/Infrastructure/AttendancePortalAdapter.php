<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Infrastructure;

use AulaX\Attendance\Application\Summary\StudentAttendancePortalQuery;
use AulaX\Attendance\Application\Summary\SubjectAttendanceSummaryView;
use AulaX\Attendance\Application\Summary\TermAttendanceSummaryView;
use AulaX\GuardianPortal\Application\Port\AttendancePortalPort;

/**
 * Bridges GuardianPortal to Attendance\Application\Summary (ADR 0009, A-06).
 */
final readonly class AttendancePortalAdapter implements AttendancePortalPort
{
    public function __construct(private StudentAttendancePortalQuery $attendance) {}

    public function riskFlagsForStudents(array $studentIds, int $schoolYearId): array
    {
        return $this->attendance->riskFlagsForStudents($studentIds, $schoolYearId);
    }

    public function attendanceForStudent(int $studentId, int $schoolYearId, string $level): array
    {
        $view = ($this->attendance)($studentId, $schoolYearId, $level);

        return [
            'terms' => array_values(array_map(fn (TermAttendanceSummaryView $t) => [
                'term' => (int) $t->term,
                'total' => $t->totalSessions,
                'present' => $t->present,
                'late' => $t->late,
                'absent' => $t->unjustifiedAbsences,
                'justified' => $t->justifiedAbsences,
                'percentage' => $t->effectivePercentage,
                'isAtRisk' => $t->atRisk,
            ], $view->terms)),
            'annual' => [
                'total' => $view->annual->totalSessions,
                'present' => $view->annual->present,
                'late' => $view->annual->late,
                'absent' => $view->annual->unjustifiedAbsences,
                'justified' => $view->annual->justifiedAbsences,
                'percentage' => $view->annual->effectivePercentage,
                'isAtRisk' => $view->annual->atRisk,
            ],
            'bySubject' => array_map(fn (SubjectAttendanceSummaryView $s) => [
                'subjectId' => $s->subjectId,
                'subjectName' => $s->subjectName,
                'total' => $s->totalSessions,
                'absent' => $s->unjustifiedAbsences,
                'justified' => $s->justifiedAbsences,
                'percentage' => $s->effectivePercentage,
                'isAtRisk' => $s->atRisk,
            ], $view->bySubject),
            'atRisk' => $view->atRisk,
            'recentIncidents' => $view->recentIncidents,
        ];
    }
}
