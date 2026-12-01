<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Domain\NotificationRepository;
use AulaX\Shared\Domain\Clock;

/**
 * Marks all unread notifications of the signed-in account in the active
 * institution as read (SPEC-019 NOT-R01.3).
 */
final readonly class MarkAllNotificationsReadHandler
{
    public function __construct(
        private NotificationRepository $notifications,
        private NotificationAccess $access,
        private Clock $clock,
    ) {}

    public function __invoke(): int
    {
        $accountId = $this->access->requireAccountId();

        return $this->notifications->markAllReadFor($accountId, $this->clock->now());
    }
}
