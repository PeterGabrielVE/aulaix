<?php

namespace App\Http\Middleware;

use AulaX\Billing\Domain\BillingPolicy;
use AulaX\Billing\Domain\Exception\BillingNotEnabledForInstitution;
use AulaX\Tenancy\Application\InstitutionSettings\InstitutionSettingsQuery;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SPEC-022 PAG-R01.1 (ADR 0019): blocks all Billing routes with 404 when the
 * active institution is public (or has not configured an eligible type).
 */
class EnsureBillingEnabled
{
    public function __construct(
        private readonly InstitutionSettingsQuery $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $type = ($this->settings)()->type;

        if (! BillingPolicy::isInstitutionTypeEligible($type)) {
            throw BillingNotEnabledForInstitution::create();
        }

        return $next($request);
    }
}
