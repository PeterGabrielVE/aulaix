<?php

declare(strict_types=1);

namespace AulaX\Tenancy\Application\AiPolicy;

use AulaX\Tenancy\Application\CurrentTenant;
use AulaX\Tenancy\Domain\InstitutionRepository;
use LogicException;

/**
 * Public Application query exposing the open institution's AI enablement and
 * monthly quota to the Ai module (A-06, SPEC-021 AIA-R02.1, ADR 0018).
 */
final readonly class InstitutionAiPolicyQuery
{
    public function __construct(
        private CurrentTenant $tenant,
        private InstitutionRepository $institutions,
    ) {}

    /**
     * @return array{enabled: bool, monthlyQuota: int}
     */
    public function __invoke(): array
    {
        $id = $this->tenant->institutionId()
            ?? throw new LogicException('AI policy lookup requires an active institution.');
        $institution = $this->institutions->byId($id)
            ?? throw new LogicException('Active institution not found.');

        return [
            'enabled' => $institution->aiEnabled,
            'monthlyQuota' => $institution->aiMonthlyQuota,
        ];
    }
}
