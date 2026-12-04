<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Billing\Domain\Exception\BillingNotEnabledForInstitution;
use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Pure authorization & institution-type eligibility rules for Billing (PAG-R01).
 */
final readonly class BillingPolicy
{
    public const string PERMISSION_MANAGE = 'gestionar-pagos';

    public const string PERMISSION_VIEW = 'ver-pagos';

    private const array ELIGIBLE_INSTITUTION_TYPES = ['privada', 'subvencionada'];

    public function __construct(
        public ?string $institutionType,
        public bool $canView,
        public bool $canManage,
    ) {}

    public static function isInstitutionTypeEligible(?string $type): bool
    {
        return $type !== null && in_array($type, self::ELIGIBLE_INSTITUTION_TYPES, true);
    }

    public function isEnabled(): bool
    {
        return self::isInstitutionTypeEligible($this->institutionType);
    }

    public function assertEnabled(): void
    {
        if (! $this->isEnabled()) {
            throw BillingNotEnabledForInstitution::create();
        }
    }

    public function assertCanView(): void
    {
        $this->assertEnabled();

        if (! $this->canView && ! $this->canManage) {
            throw new AuthorizationDenied('No tienes permiso para consultar la información de pagos del plantel.');
        }
    }

    public function assertCanManage(): void
    {
        $this->assertEnabled();

        if (! $this->canManage) {
            throw new AuthorizationDenied('No tienes permiso para gestionar cobros, pagos o conciliaciones.');
        }
    }
}

