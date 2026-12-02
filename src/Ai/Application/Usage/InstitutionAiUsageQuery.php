<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Usage;

use AulaX\Ai\Application\DTO\AiUsageSummaryView;
use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Shared\Application\PlatformReadScope;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\Clock;

/**
 * Platform-only aggregate query (ADR 0010, SPEC-014 V2, AIA-R02.5): returns
 * the open institution's monthly AI policy and aggregate counts inside
 * Platform's bounded read-only transaction. Never exposes PII or prompts.
 */
final readonly class InstitutionAiUsageQuery
{
    public function __construct(
        private AiPolicyPort $policies,
        private AiUsageRepository $usage,
        private Clock $clock,
    ) {}

    /**
     * @throws AuthorizationDenied
     */
    public function __invoke(?string $periodMonth = null): AiUsageSummaryView
    {
        PlatformReadScope::ensureActive();

        $month = $periodMonth ?? $this->clock->now()->format('Y-m');
        $policy = $this->policies->forActiveInstitution($month);
        $summary = $this->usage->summaryForMonth($month);

        return new AiUsageSummaryView(
            periodMonth: $month,
            enabled: $policy->enabled,
            monthlyQuota: $policy->monthlyQuota,
            completed: $summary['completed'],
            remaining: $policy->remaining($summary['completed']),
            failed: $summary['failed'],
            blocked: $summary['blocked'],
            byFeature: $summary['byFeature'],
        );
    }
}
