<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class EvaluationPlanDraftView
{
    /**
     * @param  list<array{name: string, description: string, weight: float}>  $activities
     */
    public function __construct(
        public array $activities,
        public float $totalWeight,
        public string $notice,
        public int $remainingQuota,
    ) {}
}
