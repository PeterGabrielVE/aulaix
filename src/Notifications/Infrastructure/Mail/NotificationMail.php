<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Clean, privacy-preserving email for institution notifications
 * (SPEC-019 NOT-R02.4, NOT-NF03): never attaches PDFs, never includes student
 * grades or health data.
 */
final class NotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $institutionName,
        public readonly string $recipientName,
        public readonly string $title,
        public readonly string $bodyText,
        public readonly ?string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[{$this->institutionName}] {$this->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.notification',
        );
    }

    /**
     * @return list<mixed>
     */
    public function attachments(): array
    {
        return [];
    }
}
