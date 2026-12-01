<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Internal inbox notification addressed to a single active account in an
 * institution (SPEC-019 NOT-R01.1 – R01.5).
 */
final class NotificationMessage
{
    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_BODY_LENGTH = 2000;

    private function __construct(
        private readonly ?NotificationId $id,
        private readonly int $recipientAccountId,
        private readonly NotificationCategory $category,
        private readonly string $title,
        private readonly string $body,
        private readonly ?string $actionUrl,
        private readonly ?string $sourceType,
        private readonly ?int $sourceId,
        private readonly ?string $dedupKey,
        private ?DateTimeImmutable $readAt,
        private readonly DateTimeImmutable $createdAt,
    ) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function create(
        int $recipientAccountId,
        NotificationCategory $category,
        string $title,
        string $body,
        ?string $actionUrl,
        DateTimeImmutable $createdAt,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $dedupKey = null,
    ): self {
        $cleanTitle = trim($title);
        $cleanBody = trim($body);

        if ($recipientAccountId <= 0) {
            throw BusinessRuleViolation::onField('recipient_account_id', 'El destinatario no es válido.');
        }

        if ($cleanTitle === '' || mb_strlen($cleanTitle) > self::MAX_TITLE_LENGTH) {
            throw BusinessRuleViolation::onField('title', 'El título debe tener entre 1 y 150 caracteres.');
        }

        if ($cleanBody === '' || mb_strlen($cleanBody) > self::MAX_BODY_LENGTH) {
            throw BusinessRuleViolation::onField('body', 'El mensaje debe tener entre 1 y 2000 caracteres.');
        }

        return new self(
            id: null,
            recipientAccountId: $recipientAccountId,
            category: $category,
            title: $cleanTitle,
            body: $cleanBody,
            actionUrl: $actionUrl !== null && trim($actionUrl) !== '' ? trim($actionUrl) : null,
            sourceType: $sourceType,
            sourceId: $sourceId,
            dedupKey: $dedupKey,
            readAt: null,
            createdAt: $createdAt,
        );
    }

    public static function reconstitute(
        NotificationId $id,
        int $recipientAccountId,
        NotificationCategory $category,
        string $title,
        string $body,
        ?string $actionUrl,
        ?string $sourceType,
        ?int $sourceId,
        ?string $dedupKey,
        ?DateTimeImmutable $readAt,
        DateTimeImmutable $createdAt,
    ): self {
        return new self(
            id: $id,
            recipientAccountId: $recipientAccountId,
            category: $category,
            title: $title,
            body: $body,
            actionUrl: $actionUrl,
            sourceType: $sourceType,
            sourceId: $sourceId,
            dedupKey: $dedupKey,
            readAt: $readAt,
            createdAt: $createdAt,
        );
    }

    public function markRead(DateTimeImmutable $at): void
    {
        if ($this->readAt === null) {
            $this->readAt = $at;
        }
    }

    public function isOwnedBy(int $accountId): bool
    {
        return $this->recipientAccountId === $accountId;
    }

    public function id(): ?NotificationId
    {
        return $this->id;
    }

    public function recipientAccountId(): int
    {
        return $this->recipientAccountId;
    }

    public function category(): NotificationCategory
    {
        return $this->category;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function actionUrl(): ?string
    {
        return $this->actionUrl;
    }

    public function sourceType(): ?string
    {
        return $this->sourceType;
    }

    public function sourceId(): ?int
    {
        return $this->sourceId;
    }

    public function dedupKey(): ?string
    {
        return $this->dedupKey;
    }

    public function readAt(): ?DateTimeImmutable
    {
        return $this->readAt;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
