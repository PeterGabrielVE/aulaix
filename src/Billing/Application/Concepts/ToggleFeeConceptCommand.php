<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Concepts;

final readonly class ToggleFeeConceptCommand
{
    public function __construct(
        public int $actorId,
        public int $conceptId,
        public bool $active,
    ) {}
}

