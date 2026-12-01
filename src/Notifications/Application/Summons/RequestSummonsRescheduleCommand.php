<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

final readonly class RequestSummonsRescheduleCommand
{
    public function __construct(
        public int $summonsId,
        public string $note,
    ) {}
}
