<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use AulaX\Notifications\Application\Port\DeliveryChannel;

final class RecordingDeliveryChannel implements DeliveryChannel
{
    /**
     * @var list<array{
     *     email: string,
     *     name: string,
     *     accountId: ?int,
     *     category: string,
     *     title: string,
     *     body: string,
     *     actionPath: ?string
     * }>
     */
    public array $sent = [];

    public function dispatchEmail(
        string $recipientEmail,
        string $recipientName,
        ?int $recipientAccountId,
        string $category,
        string $title,
        string $body,
        ?string $actionPath,
    ): void {
        $this->sent[] = [
            'email' => $recipientEmail,
            'name' => $recipientName,
            'accountId' => $recipientAccountId,
            'category' => $category,
            'title' => $title,
            'body' => $body,
            'actionPath' => $actionPath,
        ];
    }
}
