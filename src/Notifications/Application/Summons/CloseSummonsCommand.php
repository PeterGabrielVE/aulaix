<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

final readonly class CloseSummonsCommand
{
    public function __construct(
        public int $summonsId,
        public string $outcome,
        public ?string $outcomeNotes = null,
    ) {}
}
