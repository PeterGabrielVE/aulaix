<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\BillingPolicy;

interface BillingAccess
{
    public function policyFor(int $accountId): BillingPolicy;

    /**
     * @return list<array{accountId: int, email: ?string, name: string}>
     */
    public function billingManagers(): array;
}

