<?php

use App\Http\Middleware\EnsureActiveMembership;
use App\Http\Middleware\EnsureBillingEnabled;
use App\Http\Middleware\EnsurePlatformOperator;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireRecentTotp;
use App\Http\Middleware\RequireSuperAdmin;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\ResolveTenantForVerification;
use App\Http\Middleware\TrustConfiguredProxies;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\IdentityAccess\Application\Auth\HandoffRejected;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\BusinessRuleViolations;
use AulaX\Shared\Domain\Conflict;
use AulaX\Shared\Domain\NotFound;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Only APP_DOMAIN and its subdomains reach the app; any other Host
        // header is rejected before routing. Laravel skips this in local and
        // testing environments.
        $middleware->trustHosts(at: fn () => [config('app.domain')], subdomains: true);

        // Only the proxies in TRUSTED_PROXIES may set the client IP (SPEC-005).
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);

        // The central domain has its own login and home (SPEC-004).
        $isCentral = fn (Request $request) => $request->getHost() === config('app.domain');
        $middleware->redirectGuestsTo(fn (Request $request) => $isCentral($request) ? route('central.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $isCentral($request) ? route('central.home') : route('dashboard'));

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.verify' => ResolveTenantForVerification::class,
            'active' => EnsureActiveMembership::class,
            'billing.enabled' => EnsureBillingEnabled::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'platform' => EnsurePlatformOperator::class,
            'platform.super' => RequireSuperAdmin::class,
            'platform.recent-totp' => RequireRecentTotp::class,
        ]);

        // Laravel's default middleware priority list runs Authenticate
        // before any route middleware not listed in it (like our custom
        // 'tenant' alias), regardless of the order they're attached in
        // routes/web.php. Without this, a guest hitting an `auth`-protected
        // tenant route gets redirected before ResolveTenant has set the
        // {tenant} URL default, and route('login') blows up with "Missing
        // required parameter: tenant".
        // Laravel's default priority list references the *contract*
        // (Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests), not
        // the concrete Authenticate class — passing the concrete class here
        // silently no-ops (the "before" target is never found, so the
        // middleware gets appended at the very end instead).
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ResolveTenant::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Domain exceptions → HTTP, in this one place (constitution C-06,
        // SPEC-000 FND-R05). Use cases throw them; controllers never
        // translate errors themselves.
        // A rejected handoff says nothing about why: back to the central login.
        // SPEC-015 RLT-R04.2: with the institution already chosen.
        $exceptions->render(fn (HandoffRejected $e, Request $request) => redirect()->away(route('central.login', [
            'plantel' => Str::before($request->getHost(), '.'.config('app.domain')),
        ])));

        $exceptions->map(BusinessRuleViolation::class, fn (BusinessRuleViolation $e) => ValidationException::withMessages([
            $e->field() ?? 'general' => $e->getMessage(),
        ]));
        $exceptions->map(BusinessRuleViolations::class, fn (BusinessRuleViolations $e) => ValidationException::withMessages(
            $e->messagesByField(),
        ));
        $exceptions->map(AuthorizationDenied::class, fn (AuthorizationDenied $e) => new AccessDeniedHttpException($e->getMessage(), $e));
        $exceptions->map(NotFound::class, fn (NotFound $e) => new NotFoundHttpException($e->getMessage(), $e));
        $exceptions->map(Conflict::class, fn (Conflict $e) => new ConflictHttpException($e->getMessage(), $e));
        $exceptions->map(AiServiceUnavailable::class, fn (AiServiceUnavailable $e) => new ServiceUnavailableHttpException(null, $e->getMessage(), $e));
    })->create();
