<?php

declare(strict_types=1);

namespace AulaX\Platform\Application\Institutions;

use AulaX\Audit\Application\AuditContext;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Platform\Application\PlatformAccess;
use AulaX\Platform\Application\PlatformAudit;
use AulaX\Platform\Application\Port\InstitutionDirectory;
use AulaX\Platform\Application\Port\OperatorSession;
use AulaX\Platform\Domain\OperatorRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;
use AulaX\Shared\Domain\NotFound;

/**
 * A SuperAdmin with a recent TOTP updates an institution's AI enablement and
 * monthly quota (SPEC-021 AIA-R02.1, R02.5; ADR 0018), audited in
 * platform_audit_entries inside the same transaction.
 */
final readonly class SetInstitutionAiPolicyHandler
{
    public function __construct(
        private OperatorRepository $operators,
        private OperatorSession $session,
        private InstitutionDirectory $institutions,
        private AuditContext $auditContext,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    /**
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     * @throws NotFound
     */
    public function __invoke(int $institutionId, bool $enabled, int $monthlyQuota): void
    {
        $operator = PlatformAccess::superAdminWithRecentTotp($this->session, $this->operators, $this->clock);
        $this->auditContext->actAsPlatformOperator($operator->id->value);

        if ($monthlyQuota < 0 || $monthlyQuota > 100_000) {
            throw BusinessRuleViolation::onField('ai_monthly_quota', 'La cuota mensual de IA debe estar entre 0 y 100 000.');
        }

        $this->institutions->one($institutionId) ?? throw new NotFound('Ese plantel no existe.');

        $this->transactions->run(function () use ($institutionId, $enabled, $monthlyQuota): void {
            $result = $this->institutions->setAiPolicy($institutionId, $enabled, $monthlyQuota);

            if ($result['changed']) {
                $this->audit->recordForPlatform(PlatformAudit::institutionAiPolicyChanged(
                    $institutionId,
                    $result['previousEnabled'],
                    $enabled,
                    $result['previousQuota'],
                    $monthlyQuota,
                ));
            }
        });
    }
}
