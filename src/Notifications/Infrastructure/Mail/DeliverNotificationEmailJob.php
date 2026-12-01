<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Mail;

use AulaX\Tenancy\Application\CurrentTenant;
use AulaX\Tenancy\Application\InstitutionJob;
use AulaX\Tenancy\Application\InstitutionJobMiddleware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Multi-tenant queued job for delivering a single notification email
 * (SPEC-019 NOT-R02.1, R02.2, R02.5, R07.5, R07.6; ADR 0017; RLT-R03.2; RSP-R08.5).
 */
final class DeliverNotificationEmailJob implements InstitutionJob, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        private readonly int $tenantId,
        public readonly string $recipientEmail,
        public readonly string $recipientName,
        public readonly ?int $recipientAccountId,
        public readonly string $category,
        public readonly string $title,
        public readonly string $bodyText,
        public readonly ?string $actionUrl,
    ) {
        $this->afterCommit();
    }

    public function institutionId(): int
    {
        return $this->tenantId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [app(InstitutionJobMiddleware::class)];
    }

    public function handle(Mailer $mailer, CurrentTenant $tenant): void
    {
        $context = $tenant->context();

        if ($context === null) {
            return;
        }

        $mailer->to($this->recipientEmail)->send(new NotificationMail(
            institutionName: $context->name,
            recipientName: $this->recipientName,
            title: $this->title,
            bodyText: $this->bodyText,
            actionUrl: $this->actionUrl,
        ));
    }

    /**
     * Logs failure with IDs only — never email addresses or message content (S-07, NOT-R02.5).
     */
    public function failed(Throwable $exception): void
    {
        app(LoggerInterface::class)->error('Notification email delivery failed.', [
            'institution_id' => $this->tenantId,
            'recipient_account_id' => $this->recipientAccountId,
            'category' => $this->category,
            'exception' => $exception::class,
        ]);
    }
}
