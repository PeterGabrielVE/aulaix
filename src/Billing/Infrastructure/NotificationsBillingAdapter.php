<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure;

use AulaX\Billing\Application\Port\BillingNotifierPort;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use DateTimeImmutable;

final readonly class NotificationsBillingAdapter implements BillingNotifierPort
{
    public function __construct(
        private DispatchNotificationService $dispatcher,
    ) {}

    public function notify(
        string $title,
        string $body,
        ?string $actionUrl,
        array $recipients,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $dedupKey = null,
    ): int {
        $result = $this->dispatcher->dispatchForCategory(
            categoryValue: 'billing',
            title: $title,
            body: $body,
            actionUrl: $actionUrl,
            recipients: $recipients,
            sourceType: $sourceType,
            sourceId: $sourceId,
            dedupKey: $dedupKey,
        );

        return $result->uniqueRecipients;
    }

    public function reminderSentToday(int $studentId, string $dateYmd): bool
    {
        return $this->dispatcher->hasRecentDedupKey(
            "billing_reminder:{$studentId}:{$dateYmd}",
            new DateTimeImmutable("{$dateYmd} 00:00:00"),
        );
    }
}
