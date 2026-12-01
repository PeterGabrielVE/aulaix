<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Domain\NotificationPreferencesRepository;

/**
 * Reads email notification preferences for the signed-in account (SPEC-019 NOT-R02.3).
 */
final readonly class GetNotificationPreferencesQuery
{
    public function __construct(
        private NotificationPreferencesRepository $preferences,
        private NotificationAccess $access,
    ) {}

    public function __invoke(): PreferencesView
    {
        $accountId = $this->access->requireAccountId();
        $prefs = $this->preferences->forAccount($accountId);

        return new PreferencesView(
            emailAnnouncements: $prefs->emailAnnouncements,
            emailAcademic: $prefs->emailAcademic,
        );
    }
}
