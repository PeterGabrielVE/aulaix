<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Charges;

final readonly class GenerateChargesCommand
{
    public function __construct(
        public int $actorId,
        public int $conceptId,
        public string $periodKey,
        public string $dueDate,
        public ?int $studentId = null,
        public ?string $descriptionOverride = null,
    ) {}
}

