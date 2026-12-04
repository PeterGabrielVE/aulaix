<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Discounts;

final readonly class RevokeStudentDiscountCommand
{
    public function __construct(
        public int $actorId,
        public int $discountId,
    ) {}
}

