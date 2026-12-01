<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Dispatch;

final readonly class DispatchResult
{
    public function __construct(
        public int $uniqueRecipients,
        public int $accountRecipients,
        public int $emailsQueued,
    ) {}
}
