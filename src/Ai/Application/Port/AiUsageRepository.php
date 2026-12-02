<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Port;

use AulaX\Ai\Domain\AiUsageEntry;

/**
 * Persistence port for metadata-only AI usage logs under RLS (AIA-R02.3, R02.4).
 */
interface AiUsageRepository
{
    public function record(AiUsageEntry $entry): void;

    public function countCompletedInMonth(string $periodMonth): int;

    /**
     * @return array{completed: int, failed: int, blocked: int, byFeature: array<string, int>}
     */
    public function summaryForMonth(string $periodMonth): array;
}
