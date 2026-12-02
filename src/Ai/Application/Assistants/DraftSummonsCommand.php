<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

final readonly class DraftSummonsCommand
{
    public function __construct(
        public int $accountId,
        public string $reasonCategory,
        public string $keyPoints,
    ) {}
}
