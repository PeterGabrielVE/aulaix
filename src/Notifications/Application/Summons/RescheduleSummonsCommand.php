<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use DateTimeImmutable;

final readonly class RescheduleSummonsCommand
{
    public function __construct(
        public int $summonsId,
        public DateTimeImmutable $newScheduledAt,
        public ?string $newLocation,
        public string $reason,
    ) {}
}
