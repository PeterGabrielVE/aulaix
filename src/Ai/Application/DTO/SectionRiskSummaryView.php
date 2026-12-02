<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class SectionRiskSummaryView
{
    /**
     * @param  array<string, mixed>  $metrics
     */
    public function __construct(
        public string $summary,
        public bool $insufficientData,
        public array $metrics,
        public string $notice,
        public int $remainingQuota,
    ) {}
}
