<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Payments;

final readonly class RejectPaymentCommand
{
    public function __construct(
        public int $actorId,
        public int $paymentId,
        public string $reason,
    ) {}
}

