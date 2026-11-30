<?php

namespace App\Http\Middleware;

use AulaX\Tenancy\Application\ResolveTenant\InstitutionNotFound;
use AulaX\Tenancy\Application\ResolveTenant\ResolveTenantForVerificationHandler;
use AulaX\Tenancy\Application\ResolveTenant\ResolveTenantQuery;
use AulaX\Tenancy\Application\TenantActivator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Resolves the institution for the public read-only QR verification route
 * (SPEC-012 DOC-R07.5, ADR 0015), accepting both active and inactive
 * institutions without exposing their status and enforcing PostgreSQL
 * `SET TRANSACTION READ ONLY` + Row Level Security for the entire request.
 */
class ResolveTenantForVerification
{
    public function __construct(
        private readonly ResolveTenantForVerificationHandler $resolveTenant,
        private readonly TenantActivator $tenantActivator,
    ) {}

    /**
     * @throws InstitutionNotFound
     */
    public function handle(Request $request, Closure $next): Response
    {
        $subdomain = $request->route('tenant');
        $institution = ($this->resolveTenant)(new ResolveTenantQuery($subdomain));

        return $this->tenantActivator->forReadOnlyRequest($institution, function () use ($request, $next, $subdomain) {
            URL::defaults(['tenant' => $subdomain]);
            $request->route()->forgetParameter('tenant');

            $response = $next($request);

            if ($response instanceof StreamedResponse) {
                throw new LogicException('A verification request can not answer with a stream.');
            }

            return $response;
        });
    }
}
