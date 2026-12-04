<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Discounts;

final readonly class UpsertStudentDiscountCommand
{
    public function __construct(
        public int $actorId,
        public int $schoolYearId,
        public int $studentId,
        public ?int $conceptId,
        public string $discountType,
        public string $valueInput,
        public string $reason,
    ) {}
}

