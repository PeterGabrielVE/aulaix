<?php

declare(strict_types=1);

namespace AulaX\Tenancy\Application;

use Closure;

/**
 * Public Application contract for the multi-tenant job middleware
 * (SPEC-015 RLT-R03.2, SPEC-017 RSP-R08.5, SPEC-019 ADR 0017) so other modules'
 * queued jobs stay free of Tenancy\Infrastructure imports (A-06).
 */
interface InstitutionJobMiddleware
{
    public function handle(object $job, Closure $next): mixed;
}
