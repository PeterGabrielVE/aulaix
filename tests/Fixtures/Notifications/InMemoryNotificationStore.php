<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use AulaX\Notifications\Application\Port\InboxDirectory;
use AulaX\Notifications\Domain\NotificationId;
use AulaX\Notifications\Domain\NotificationMessage;
use AulaX\Notifications\Domain\NotificationRepository;
use DateTimeImmutable;

final class InMemoryNotificationStore implements InboxDirectory, NotificationRepository
{
    /** @var array<int, NotificationMessage> */
    public array $notifications = [];

    public int $bulkInsertCalls = 0;

    private int $nextNotificationId = 1;

    public function findById(NotificationId $id): ?NotificationMessage
    {
        return $this->notifications[$id->value] ?? null;
    }

    public function save(NotificationMessage $message): NotificationId
    {
        $id = $message->id()?->value ?? $this->nextNotificationId++;
        $this->notifications[$id] = NotificationMessage::reconstitute(
            id: NotificationId::fromInt($id),
            recipientAccountId: $message->recipientAccountId(),
            category: $message->category(),
            title: $message->title(),
            body: $message->body(),
            actionUrl: $message->actionUrl(),
            sourceType: $message->sourceType(),
            sourceId: $message->sourceId(),
            dedupKey: $message->dedupKey(),
            readAt: $message->readAt(),
            createdAt: $message->createdAt(),
        );

        return NotificationId::fromInt($id);
    }

    public function saveMany(array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $this->bulkInsertCalls++;

        foreach ($messages as $message) {
            $this->save($message);
        }
    }

    public function markAllReadFor(int $accountId, DateTimeImmutable $at): int
    {
        $updated = 0;

        foreach ($this->notifications as $id => $message) {
            if ($message->recipientAccountId() === $accountId && $message->readAt() === null) {
                $message->markRead($at);
                $this->notifications[$id] = $message;
                $updated++;
            }
        }

        return $updated;
    }

    public function existsRecentWithDedupKey(string $dedupKey, DateTimeImmutable $since): bool
    {
        foreach ($this->notifications as $message) {
            if ($message->dedupKey() === $dedupKey && $message->createdAt() >= $since) {
                return true;
            }
        }

        return false;
    }

    public function unreadCountFor(int $accountId): int
    {
        $count = 0;

        foreach ($this->notifications as $message) {
            if ($message->recipientAccountId() === $accountId && $message->readAt() === null) {
                $count++;
            }
        }

        return $count;
    }

    public function paginateFor(int $accountId, bool $onlyUnread, int $page, int $perPage = 20): array
    {
        $filtered = array_values(array_filter(
            $this->notifications,
            fn (NotificationMessage $m) => $m->recipientAccountId() === $accountId
                && (! $onlyUnread || $m->readAt() === null),
        ));

        usort($filtered, fn (NotificationMessage $a, NotificationMessage $b) => [
            $b->createdAt()->getTimestamp(),
            (int) $b->id()?->value,
        ] <=> [
            $a->createdAt()->getTimestamp(),
            (int) $a->id()?->value,
        ]);

        $total = count($filtered);
        $slice = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        return [
            'items' => array_map(fn (NotificationMessage $m) => [
                'id' => (int) $m->id()?->value,
                'category' => $m->category()->value,
                'title' => $m->title(),
                'body' => $m->body(),
                'actionUrl' => $m->actionUrl(),
                'readAt' => $m->readAt()?->format('c'),
                'createdAt' => $m->createdAt()->format('c'),
            ], $slice),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
        ];
    }

    public function readCountsForAnnouncements(array $announcementIds): array
    {
        $counts = [];
        $wanted = array_flip($announcementIds);

        foreach ($this->notifications as $message) {
            if ($message->sourceType() !== 'announcement' || $message->sourceId() === null || $message->readAt() === null) {
                continue;
            }

            if (isset($wanted[$message->sourceId()])) {
                $counts[$message->sourceId()] = ($counts[$message->sourceId()] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
