<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure;

use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Domain\BillingPolicy;
use AulaX\IdentityAccess\Application\Members\ActiveMembersByRoleQuery;
use AulaX\Tenancy\Application\InstitutionSettings\InstitutionSettingsQuery;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Factory as Auth;

final readonly class GateBillingAccess implements BillingAccess
{
    public function __construct(
        private Gate $gate,
        private Auth $auth,
        private InstitutionSettingsQuery $institutionSettings,
        private ActiveMembersByRoleQuery $membersByRole,
    ) {}

    public function policyFor(int $accountId): BillingPolicy
    {
        $type = ($this->institutionSettings)()->type;
        $user = $this->auth->guard()->user();

        if ($user === null || (int) $user->getAuthIdentifier() !== $accountId) {
            return new BillingPolicy($type, false, false);
        }

        return new BillingPolicy(
            institutionType: $type,
            canView: $this->gate->allows(BillingPolicy::PERMISSION_VIEW),
            canManage: $this->gate->allows(BillingPolicy::PERMISSION_MANAGE),
        );
    }

    public function billingManagers(): array
    {
        return array_map(
            fn (array $m) => ['accountId' => $m['accountId'], 'email' => $m['email'], 'name' => $m['name']],
            ($this->membersByRole)(['Administrador']),
        );
    }
}

