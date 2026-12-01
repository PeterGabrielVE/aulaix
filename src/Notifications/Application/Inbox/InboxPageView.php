<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

final readonly class InboxPageView
{
    /**
     * @param  list<array{
     *     id: int,
     *     category: string,
     *     title: string,
     *     body: string,
     *     actionUrl: ?string,
     *     readAt: ?string,
     *     createdAt: string
     * }>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
        public int $lastPage,
        public int $unreadCount,
        public bool $onlyUnread,
    ) {}
}
