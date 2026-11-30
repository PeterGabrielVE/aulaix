<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Justify;

final readonly class JustifiedRangeResult
{
    public function __construct(
        public int $updatedCount,
        public int $closedTermCount,
    ) {}
}
