<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application;

use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\DateRange;
use AulaX\Attendance\Domain\JustificationReason;
use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\FieldChange;

/**
 * Audit log entries of SPEC-018 (ASI-R03.4, R04.2, R09.1): records at session
 * and justification level (never flooding audit_logs with one row per student).
 */
final class AttendanceAudit
{
    public static function sessionRecorded(AttendanceSession $session, bool $isUpdate): AuditEvent
    {
        $summary = $session->summary();

        return AuditEvent::of('attendance.session.recorded', AuditSubject::of('attendance_session', (int) $session->id()?->value), [
            FieldChange::of('is_update', null, $isUpdate),
            FieldChange::of('section_id', null, $session->sectionId()),
            FieldChange::of('subject_id', null, $session->subjectId()),
            FieldChange::of('term', null, $session->term()),
            FieldChange::of('occurred_on', null, $session->occurredOnDate()),
            FieldChange::of('total', null, $summary->totalSessions),
            FieldChange::of('absences', null, $summary->unjustifiedAbsences),
        ]);
    }

    public static function closedTermCorrected(AttendanceSession $session, bool $isUpdate, string $reason): AuditEvent
    {
        $summary = $session->summary();

        return AuditEvent::of('attendance.session.corrected', AuditSubject::of('attendance_session', (int) $session->id()?->value), [
            FieldChange::of('is_update', null, $isUpdate),
            FieldChange::of('section_id', null, $session->sectionId()),
            FieldChange::of('subject_id', null, $session->subjectId()),
            FieldChange::of('term', null, $session->term()),
            FieldChange::of('occurred_on', null, $session->occurredOnDate()),
            FieldChange::of('total', null, $summary->totalSessions),
            FieldChange::of('reason', null, $reason),
        ]);
    }

    public static function absenceJustified(
        AttendanceSession $session,
        int $studentId,
        JustificationReason $reason,
        bool $isClosedTerm,
    ): AuditEvent {
        return AuditEvent::of('attendance.absence.justified', AuditSubject::of('attendance_session', (int) $session->id()?->value), [
            FieldChange::of('student_id', null, $studentId),
            FieldChange::of('section_id', null, $session->sectionId()),
            FieldChange::of('subject_id', null, $session->subjectId()),
            FieldChange::of('term', null, $session->term()),
            FieldChange::of('occurred_on', null, $session->occurredOnDate()),
            FieldChange::of('closed_term', null, $isClosedTerm),
            FieldChange::of('reason', null, $reason->value),
        ]);
    }

    public static function absencesJustifiedRange(
        int $studentId,
        int $schoolYearId,
        DateRange $range,
        int $updatedCount,
        int $closedTermCount,
        JustificationReason $reason,
    ): AuditEvent {
        return AuditEvent::of('attendance.absences.justified_range', AuditSubject::of('student', $studentId), [
            FieldChange::of('school_year_id', null, $schoolYearId),
            FieldChange::of('from', null, $range->fromDate()),
            FieldChange::of('to', null, $range->toDate()),
            FieldChange::of('updated_count', null, $updatedCount),
            FieldChange::of('closed_term_count', null, $closedTermCount),
            FieldChange::of('reason', null, $reason->value),
        ]);
    }
}
