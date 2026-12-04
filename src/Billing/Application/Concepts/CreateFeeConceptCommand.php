<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Concepts;

final readonly class CreateFeeConceptCommand
{
    /**
     * @param  list<string>  $scopeValues
     */
    public function __construct(
        public int $actorId,
        public int $schoolYearId,
        public string $name,
        public string $type,
        public string $amountUsdDecimal,
        public string $scopeType = 'all',
        public array $scopeValues = [],
        public ?int $dueDay = null,
    ) {}
}

