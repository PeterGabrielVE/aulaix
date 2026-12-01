<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\FieldChange;
use AulaX\Notifications\Domain\Announcement;
use AulaX\Notifications\Domain\Summons;

/**
 * Audit trail events for summons lifecycle and sent announcements
 * (SPEC-019 NOT-R07.3; constitution S-07: IDs and metadata only, never PII
 * emails or sensitive content).
 */
final class NotificationAudit
{
    public static function summonsCreated(Summons $summons, int $summonsId): AuditEvent
    {
        return AuditEvent::of('notifications.summons.created', AuditSubject::of('summons', $summonsId), [
            FieldChange::of('student_id', null, $summons->studentId()),
            FieldChange::of('section_id', null, $summons->sectionId()),
            FieldChange::of('grade_code', null, $summons->gradeCode()),
            FieldChange::of('reason_category', null, $summons->reasonCategory()->value),
            FieldChange::of('scheduled_at', null, $summons->scheduledAt()->format('c')),
        ]);
    }

    public static function summonsRescheduled(
        Summons $summons,
        string $previousScheduledAt,
        string $reason,
    ): AuditEvent {
        return AuditEvent::of('notifications.summons.rescheduled', AuditSubject::of('summons', (int) $summons->id()?->value), [
            FieldChange::of('student_id', null, $summons->studentId()),
            FieldChange::of('scheduled_at', $previousScheduledAt, $summons->scheduledAt()->format('c')),
            FieldChange::of('reason', null, $reason),
        ]);
    }

    public static function summonsClosed(Summons $summons): AuditEvent
    {
        return AuditEvent::of('notifications.summons.closed', AuditSubject::of('summons', (int) $summons->id()?->value), [
            FieldChange::of('student_id', null, $summons->studentId()),
            FieldChange::of('status', null, $summons->status()->value),
            FieldChange::of('has_outcome_notes', null, $summons->outcomeNotes() !== null),
        ]);
    }

    public static function summonsCancelled(Summons $summons): AuditEvent
    {
        return AuditEvent::of('notifications.summons.cancelled', AuditSubject::of('summons', (int) $summons->id()?->value), [
            FieldChange::of('student_id', null, $summons->studentId()),
            FieldChange::of('cancel_reason', null, $summons->cancelReason()),
        ]);
    }

    public static function announcementSent(Announcement $announcement, int $announcementId): AuditEvent
    {
        return AuditEvent::of('notifications.announcement.sent', AuditSubject::of('announcement', $announcementId), [
            FieldChange::of('audience_type', null, $announcement->audience->type),
            FieldChange::of('audience_level', null, $announcement->audience->level),
            FieldChange::of('audience_grade', null, $announcement->audience->grade),
            FieldChange::of('audience_section_id', null, $announcement->audience->sectionId),
            FieldChange::of('target_roles', null, $announcement->audience->targetRoles),
            FieldChange::of('recipient_count', null, $announcement->recipientCount),
            FieldChange::of('account_recipient_count', null, $announcement->accountRecipientCount),
        ]);
    }
}
