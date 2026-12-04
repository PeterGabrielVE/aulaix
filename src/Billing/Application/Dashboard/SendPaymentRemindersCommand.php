<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Dashboard;

final readonly class SendPaymentRemindersCommand
{
    /**
     * @param  list<int>|null  $studentIds  When null, targets all overdue students in $schoolYearId.
     */
    public function __construct(
        public int $actorId,
        public int $schoolYearId,
        public ?array $studentIds = null,
    ) {}
}

