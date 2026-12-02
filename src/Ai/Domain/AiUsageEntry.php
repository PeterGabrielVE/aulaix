<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

use DateTimeImmutable;

/**
 * Immutable metadata-only record of an AI invocation (AIA-R02.3, AIA-NF03).
 * Never stores prompts, responses, student names, IDs or medical details.
 */
final readonly class AiUsageEntry
{
    public function __construct(
        public int $accountId,
        public AiFeature $feature,
        public string $periodMonth,
        public AiUsageStatus $status,
        public string $provider,
        public ?string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $latencyMs,
        public DateTimeImmutable $createdAt,
    ) {}
}
