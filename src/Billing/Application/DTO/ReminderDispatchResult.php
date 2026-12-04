<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\DTO;

final readonly class ReminderDispatchResult
{
    public function __construct(
        public int $studentsNotified,
        public int $skippedCooldown,
        public int $skippedNoRecipients,
    ) {}
}

