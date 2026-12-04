<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

interface BillingNotifierPort
{
    /**
     * @param  list<array{accountId: ?int, email: ?string, name: string}>  $recipients
     */
    public function notify(
        string $title,
        string $body,
        ?string $actionUrl,
        array $recipients,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $dedupKey = null,
    ): int;

    /**
     * Checks if a payment reminder for this student was already sent on this date (24h cooldown, PAG-R07.2).
     */
    public function reminderSentToday(int $studentId, string $dateYmd): bool;
}

