<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\DTO;

final readonly class ChargeGenerationResult
{
    public function __construct(
        public int $created,
        public int $skippedDuplicates,
        public int $waived,
    ) {}
}

