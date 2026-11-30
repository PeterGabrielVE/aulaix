<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Justify;

final readonly class JustifyAbsenceCommand
{
    public function __construct(
        public int $recordId,
        public string $reason,
    ) {}
}
