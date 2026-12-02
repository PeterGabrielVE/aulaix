<?php

declare(strict_types=1);

namespace AulaX\Ai\Infrastructure;

use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Domain\AiPolicy;
use AulaX\Tenancy\Application\AiPolicy\InstitutionAiPolicyQuery;

/**
 * Bridges Ai to Tenancy\Application\AiPolicy (A-06, ADR 0018).
 */
final readonly class TenancyAiPolicyAdapter implements AiPolicyPort
{
    public function __construct(private InstitutionAiPolicyQuery $policy) {}

    public function forActiveInstitution(string $periodMonth): AiPolicy
    {
        $raw = ($this->policy)();

        return AiPolicy::of($raw['enabled'], $raw['monthlyQuota'], $periodMonth);
    }
}
