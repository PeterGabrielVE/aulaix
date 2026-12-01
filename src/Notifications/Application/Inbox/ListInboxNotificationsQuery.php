<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\Port\InboxDirectory;

/**
 * Lists paginated internal notifications for the signed-in member
 * (SPEC-019 NOT-R01.2, R01.5, NOT-NF02).
 */
final readonly class ListInboxNotificationsQuery
{
    public function __construct(
        private InboxDirectory $inbox,
        private NotificationAccess $access,
    ) {}

    public function __invoke(bool $onlyUnread = false, int $page = 1, int $perPage = 20): InboxPageView
    {
        $accountId = $this->access->requireAccountId();
        $safePage = max(1, $page);
        $safePerPage = max(1, min(50, $perPage));

        $paginated = $this->inbox->paginateFor($accountId, $onlyUnread, $safePage, $safePerPage);
        $unreadCount = $this->inbox->unreadCountFor($accountId);
        $lastPage = max(1, (int) ceil($paginated['total'] / $safePerPage));

        return new InboxPageView(
            items: $paginated['items'],
            total: $paginated['total'],
            page: $paginated['page'],
            perPage: $paginated['perPage'],
            lastPage: $lastPage,
            unreadCount: $unreadCount,
            onlyUnread: $onlyUnread,
        );
    }
}
