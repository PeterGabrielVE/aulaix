<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Charges;

final readonly class VoidChargeCommand
{
    public function __construct(
        public int $actorId,
        public int $chargeId,
        public string $reason,
    ) {}
}

