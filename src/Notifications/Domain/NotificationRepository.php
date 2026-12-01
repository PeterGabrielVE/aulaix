<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use DateTimeImmutable;

interface NotificationRepository
{
    public function findById(NotificationId $id): ?NotificationMessage;

    /**
     * Persists a single notification message (insert or update read_at).
     */
    public function save(NotificationMessage $message): NotificationId;

    /**
     * Bulk inserts many inbox notifications in a single SQL statement (NOT-NF02).
     *
     * @param  list<NotificationMessage>  $messages
     */
    public function saveMany(array $messages): void;

    /**
     * Marks all unread notifications of $accountId in the active institution
     * as read and returns the updated row count.
     */
    public function markAllReadFor(int $accountId, DateTimeImmutable $at): int;

    /**
     * Checks whether any notification with $dedupKey was created on or after
     * $since (7-day attendance risk cooldown, NOT-R03.3).
     */
    public function existsRecentWithDedupKey(string $dedupKey, DateTimeImmutable $since): bool;
}
