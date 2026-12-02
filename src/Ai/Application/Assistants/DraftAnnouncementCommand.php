<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

final readonly class DraftAnnouncementCommand
{
    public function __construct(
        public int $accountId,
        public string $topic,
        public string $audienceLabel,
        public string $tone = 'informative',
    ) {}
}
