<?php

declare(strict_types=1);

namespace AulaX\Tenancy\Application\Administration;

use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\InstitutionId;
use AulaX\Shared\Domain\NotFound;
use AulaX\Tenancy\Application\InstitutionStatusLock;
use AulaX\Tenancy\Domain\InstitutionRepository;

/**
 * Platform-only command to update an institution's AI enablement and monthly
 * quota (SPEC-021 AIA-R02.1, R02.5; ADR 0018). Enforced exclusively for
 * AulaX\Platform by LayersTest.php.
 */
final readonly class SetInstitutionAiPolicyHandler
{
    public function __construct(
        private InstitutionRepository $institutions,
        private InstitutionStatusLock $locks,
    ) {}

    /**
     * @return array{previousEnabled: bool, previousQuota: int, changed: bool}
     *
     * @throws BusinessRuleViolation
     * @throws NotFound
     */
    public function __invoke(InstitutionId $id, bool $enabled, int $monthlyQuota): array
    {
        $this->locks->exclusive($id);
        $institution = $this->institutions->byId($id) ?? throw new NotFound('Ese plantel no existe.');
        $updated = $institution->withAiPolicy($enabled, $monthlyQuota);

        $changed = $institution->aiEnabled !== $updated->aiEnabled
            || $institution->aiMonthlyQuota !== $updated->aiMonthlyQuota;

        if ($changed) {
            $this->institutions->saveAiPolicy($updated);
        }

        return [
            'previousEnabled' => $institution->aiEnabled,
            'previousQuota' => $institution->aiMonthlyQuota,
            'changed' => $changed,
        ];
    }
}
