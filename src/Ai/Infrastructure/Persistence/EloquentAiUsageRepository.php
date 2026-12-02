<?php

declare(strict_types=1);

namespace AulaX\Ai\Infrastructure\Persistence;

use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Ai\Domain\AiUsageEntry;
use AulaX\Ai\Domain\AiUsageStatus;
use Illuminate\Support\Facades\DB;

/**
 * Persistence adapter for metadata-only ai_usage_logs under PostgreSQL RLS
 * (SPEC-021 AIA-R02.3, R02.4, R08.2, AIA-NF03). Never stores prompts or PII.
 */
final readonly class EloquentAiUsageRepository implements AiUsageRepository
{
    public function record(AiUsageEntry $entry): void
    {
        DB::table('ai_usage_logs')->insert([
            'account_id' => $entry->accountId,
            'feature' => $entry->feature->value,
            'period_month' => $entry->periodMonth,
            'status' => $entry->status->value,
            'provider' => mb_substr($entry->provider, 0, 40),
            'model' => $entry->model !== null ? mb_substr($entry->model, 0, 80) : null,
            'input_tokens' => max(0, $entry->inputTokens),
            'output_tokens' => max(0, $entry->outputTokens),
            'latency_ms' => max(0, $entry->latencyMs),
            'created_at' => $entry->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function countCompletedInMonth(string $periodMonth): int
    {
        return (int) DB::table('ai_usage_logs')
            ->where('period_month', $periodMonth)
            ->where('status', AiUsageStatus::Completed->value)
            ->count();
    }

    public function summaryForMonth(string $periodMonth): array
    {
        $statusCounts = DB::table('ai_usage_logs')
            ->where('period_month', $periodMonth)
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) AS total')
            ->pluck('total', 'status')
            ->map(fn (mixed $v) => (int) $v)
            ->all();

        $byFeature = DB::table('ai_usage_logs')
            ->where('period_month', $periodMonth)
            ->where('status', AiUsageStatus::Completed->value)
            ->groupBy('feature')
            ->selectRaw('feature, COUNT(*) AS total')
            ->pluck('total', 'feature')
            ->map(fn (mixed $v) => (int) $v)
            ->all();

        return [
            'completed' => $statusCounts[AiUsageStatus::Completed->value] ?? 0,
            'failed' => $statusCounts[AiUsageStatus::Failed->value] ?? 0,
            'blocked' => $statusCounts[AiUsageStatus::Blocked->value] ?? 0,
            'byFeature' => $byFeature,
        ];
    }
}
