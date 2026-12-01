<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Port;

/**
 * Light CQRS read port for inbox pagination, topbar unread badge and
 * announcement read counts (constitution A-08, SPEC-019 NOT-NF02, ADR 0017).
 */
interface InboxDirectory
{
    public function unreadCountFor(int $accountId): int;

    /**
     * @return array{
     *     items: list<array{
     *         id: int,
     *         category: string,
     *         title: string,
     *         body: string,
     *         actionUrl: ?string,
     *         readAt: ?string,
     *         createdAt: string
     *     }>,
     *     total: int,
     *     page: int,
     *     perPage: int
     * }
     */
    public function paginateFor(int $accountId, bool $onlyUnread, int $page, int $perPage = 20): array;

    /**
     * Counts how many account recipients marked their notification as read for
     * each announcement ID (single SQL GROUP BY query).
     *
     * @param  list<int>  $announcementIds
     * @return array<int, int> announcementId => readCount
     */
    public function readCountsForAnnouncements(array $announcementIds): array;
}
