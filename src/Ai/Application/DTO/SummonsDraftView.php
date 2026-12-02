<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class SummonsDraftView
{
    public function __construct(
        public string $detail,
        public string $notice,
        public int $remainingQuota,
    ) {}
}
