<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Immutable institution announcement / circular once sent (SPEC-019 NOT-R06.1, R06.4).
 */
final readonly class Announcement
{
    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_BODY_LENGTH = 2000;

    private function __construct(
        public ?AnnouncementId $id,
        public int $authorAccountId,
        public string $title,
        public string $body,
        public AnnouncementAudience $audience,
        public int $recipientCount,
        public int $accountRecipientCount,
        public DateTimeImmutable $sentAt,
    ) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function create(
        int $authorAccountId,
        string $title,
        string $body,
        AnnouncementAudience $audience,
        int $recipientCount,
        int $accountRecipientCount,
        DateTimeImmutable $sentAt,
    ): self {
        $cleanTitle = trim($title);
        $cleanBody = trim($body);

        if ($cleanTitle === '' || mb_strlen($cleanTitle) > self::MAX_TITLE_LENGTH) {
            throw BusinessRuleViolation::onField('title', 'El título del comunicado debe tener entre 1 y 150 caracteres.');
        }

        if ($cleanBody === '' || mb_strlen($cleanBody) > self::MAX_BODY_LENGTH) {
            throw BusinessRuleViolation::onField('body', 'El cuerpo del comunicado debe tener entre 1 y 2000 caracteres.');
        }

        return new self(
            id: null,
            authorAccountId: $authorAccountId,
            title: $cleanTitle,
            body: $cleanBody,
            audience: $audience,
            recipientCount: max(0, $recipientCount),
            accountRecipientCount: max(0, $accountRecipientCount),
            sentAt: $sentAt,
        );
    }

    public static function reconstitute(
        AnnouncementId $id,
        int $authorAccountId,
        string $title,
        string $body,
        AnnouncementAudience $audience,
        int $recipientCount,
        int $accountRecipientCount,
        DateTimeImmutable $sentAt,
    ): self {
        return new self(
            id: $id,
            authorAccountId: $authorAccountId,
            title: $title,
            body: $body,
            audience: $audience,
            recipientCount: $recipientCount,
            accountRecipientCount: $accountRecipientCount,
            sentAt: $sentAt,
        );
    }
}
