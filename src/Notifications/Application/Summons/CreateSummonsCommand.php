<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use DateTimeImmutable;

final readonly class CreateSummonsCommand
{
    public function __construct(
        public int $studentId,
        public DateTimeImmutable $scheduledAt,
        public string $location,
        public string $reasonCategory,
        public string $detail,
    ) {}
}
