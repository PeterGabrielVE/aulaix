<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Announcements;

final readonly class SendAnnouncementCommand
{
    public function __construct(
        public string $title,
        public string $body,
        public string $audienceType,
        public string $targetRoles,
        public ?string $audienceLevel = null,
        public ?string $audienceGrade = null,
        public ?int $audienceSectionId = null,
    ) {}
}
