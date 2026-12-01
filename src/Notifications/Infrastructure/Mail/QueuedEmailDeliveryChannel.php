<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Mail;

use AulaX\Notifications\Application\Port\DeliveryChannel;
use AulaX\Tenancy\Application\CurrentTenant;

/**
 * Enqueues tenant-scoped notification emails after the database transaction
 * commits (SPEC-019 NOT-R02.1, R02.2; ADR 0017).
 */
final readonly class QueuedEmailDeliveryChannel implements DeliveryChannel
{
    public function __construct(
        private CurrentTenant $tenant,
        private string $appDomain,
        private string $scheme = 'https',
    ) {}

    public function dispatchEmail(
        string $recipientEmail,
        string $recipientName,
        ?int $recipientAccountId,
        string $category,
        string $title,
        string $body,
        ?string $actionPath,
    ): void {
        $context = $this->tenant->context();

        if ($context === null) {
            return;
        }

        $email = trim($recipientEmail);

        if ($email === '') {
            return;
        }

        $actionUrl = null;

        if ($actionPath !== null && trim($actionPath) !== '') {
            $path = str_starts_with($actionPath, '/') ? $actionPath : '/'.$actionPath;
            $actionUrl = "{$this->scheme}://{$context->subdomain}.{$this->appDomain}{$path}";
        }

        DeliverNotificationEmailJob::dispatch(
            tenantId: $context->institutionId->value,
            recipientEmail: $email,
            recipientName: $recipientName,
            recipientAccountId: $recipientAccountId,
            category: $category,
            title: $title,
            bodyText: $body,
            actionUrl: $actionUrl,
        );
    }
}
