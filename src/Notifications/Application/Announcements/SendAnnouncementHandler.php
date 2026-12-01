<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Announcements;

use AulaX\Audit\Application\AuditTrail;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\NotificationAudit;
use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\Announcement;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\AnnouncementId;
use AulaX\Notifications\Domain\AnnouncementRepository;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationNotFound;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;

/**
 * Sends an immutable institutional announcement to the selected audience and
 * target roles, deduplicating recipients, bulk-persisting inbox items,
 * enqueueing preference-aware emails and recording a single audit entry
 * (SPEC-019 NOT-R06.1 – R06.5, R07.3, NOT-NF02).
 */
final readonly class SendAnnouncementHandler
{
    public function __construct(
        private AnnouncementRepository $announcements,
        private AcademicScopeFacts $academic,
        private AudienceDirectory $audience,
        private NotificationAccess $access,
        private DispatchNotificationService $dispatcher,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(SendAnnouncementCommand $command): AnnouncementId
    {
        $actor = $this->access->resolveActor();

        $audience = AnnouncementAudience::of(
            type: $command->audienceType,
            targetRoles: $command->targetRoles,
            level: $command->audienceLevel,
            grade: $command->audienceGrade,
            sectionId: $command->audienceSectionId,
        );

        $resolvedSectionGradeCode = null;

        if ($audience->type === AnnouncementAudience::TYPE_SECTION && $audience->sectionId !== null) {
            $yearId = $this->academic->activeSchoolYearId();
            $section = $yearId !== null ? $this->academic->sectionInYear($yearId, $audience->sectionId) : null;

            if ($section === null) {
                throw NotificationNotFound::section();
            }

            $resolvedSectionGradeCode = $section['gradeCode'];
            $audience = AnnouncementAudience::of(
                type: AnnouncementAudience::TYPE_SECTION,
                targetRoles: $audience->targetRoles,
                grade: $resolvedSectionGradeCode,
                sectionId: $audience->sectionId,
            );
        }

        $this->access->ensureCanSendAnnouncementTo($actor, $audience, $resolvedSectionGradeCode);

        $rawRecipients = $this->audience->recipientsForAnnouncement($audience);
        $normalized = $this->dispatcher->normalizeRecipients($rawRecipients);

        return $this->transactions->run(function () use ($command, $actor, $audience, $normalized): AnnouncementId {
            $announcement = Announcement::create(
                authorAccountId: $actor->accountId,
                title: $command->title,
                body: $command->body,
                audience: $audience,
                recipientCount: $normalized['uniqueRecipients'],
                accountRecipientCount: $normalized['accountRecipients'],
                sentAt: $this->clock->now(),
            );

            $announcementId = $this->announcements->save($announcement);
            $this->audit->record(NotificationAudit::announcementSent($announcement, $announcementId->value));

            $this->dispatcher->dispatch(
                category: NotificationCategory::Announcement,
                title: $announcement->title,
                body: $announcement->body,
                actionUrl: '/notificaciones',
                recipients: $normalized['normalized'],
                sourceType: 'announcement',
                sourceId: $announcementId->value,
            );

            return $announcementId;
        });
    }
}
