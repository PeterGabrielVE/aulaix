<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Domain\NotificationPreferencesRepository;

/**
 * Updates email notification preferences for the signed-in account in the
 * active institution (SPEC-019 NOT-R02.3).
 */
final readonly class UpdateNotificationPreferencesHandler
{
    public function __construct(
        private NotificationPreferencesRepository $preferences,
        private NotificationAccess $access,
    ) {}

    public function __invoke(bool $emailAnnouncements, bool $emailAcademic): PreferencesView
    {
        $accountId = $this->access->requireAccountId();
        $updated = $this->preferences
            ->forAccount($accountId)
            ->withEmailSettings($emailAnnouncements, $emailAcademic);

        $this->preferences->save($updated);

        return new PreferencesView(
            emailAnnouncements: $updated->emailAnnouncements,
            emailAcademic: $updated->emailAcademic,
        );
    }
}
