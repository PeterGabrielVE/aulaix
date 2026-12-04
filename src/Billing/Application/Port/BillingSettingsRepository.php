<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\BillingSettings;

interface BillingSettingsRepository
{
    public function current(): BillingSettings;

    public function save(BillingSettings $settings): void;

    /**
     * Atomically reserves and returns the next sequential receipt number for the
     * active institution using row-level locking (`SELECT ... FOR UPDATE`, ADR 0019).
     */
    public function reserveNextReceiptNumber(): int;
}

