<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class AiUsageSummaryView
{
    /**
     * @param  array<string, int>  $byFeature
     */
    public function __construct(
        public string $periodMonth,
        public bool $enabled,
        public int $monthlyQuota,
        public int $completed,
        public int $remaining,
        public int $failed,
        public int $blocked,
        public array $byFeature,
    ) {}
}
