<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\Port\InboxDirectory;

/**
 * Returns unread notification count for the topbar badge (SPEC-019 NOT-R01.1, NOT-NF02).
 */
final readonly class UnreadNotificationCountQuery
{
    public function __construct(
        private InboxDirectory $inbox,
        private NotificationAccess $access,
    ) {}

    public function __invoke(?int $accountId = null): int
    {
        $resolvedAccountId = $accountId ?? $this->access->requireAccountId();

        return $this->inbox->unreadCountFor($resolvedAccountId);
    }
}
