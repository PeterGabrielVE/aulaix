<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class AnnouncementDraftView
{
    public function __construct(
        public string $title,
        public string $body,
        public string $notice,
        public int $remainingQuota,
    ) {}
}
