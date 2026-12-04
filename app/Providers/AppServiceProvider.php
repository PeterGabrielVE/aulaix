<?php

namespace App\Providers;

use AulaX\Platform\Application\Port\OperatorSession;
use AulaX\Tenancy\Application\CurrentTenant;
use AulaX\Tenancy\Application\TenantActivationHook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->tag(SpatiePermissionTeamHook::class, TenantActivationHook::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // SPEC-009 EST-NF04: per institution, so transfer requests can not be
        // used to find out where students are.
        RateLimiter::for('transfer-requests', fn () => Limit::perHour(20)->by(
            'transfer-requests:'.$this->app->make(CurrentTenant::class)->institutionId()?->value,
        ));

        // SPEC-014 PLT-NF03: every attempt counts, whatever failed (V5).
        RateLimiter::for('platform-login', fn (Request $request) => Limit::perMinute(5)->by(
            'platform-login:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip(),
        ));
        // SPEC-017 RSP-R03.1: per operator and IP, matching platform-login.
        RateLimiter::for('platform-confirm', fn (Request $request) => Limit::perMinute(5)->by(
            'platform-confirm:'.$this->app->make(OperatorSession::class)->current()?->value.'|'.$request->ip(),
        ));
        RateLimiter::for('platform-links', fn (Request $request) => Limit::perMinute(10)->by('platform-links:'.$request->ip()));

        // SPEC-012 DOC-NF03 (S-06): public QR verification rate limit per institution and IP.
        RateLimiter::for('document-verification', fn (Request $request) => Limit::perMinute(30)->by(
            'document-verification:'.mb_strtolower((string) $request->route('tenant')).'|'.$request->ip(),
        ));

        // SPEC-019 NOT-NF01 (S-06): institutional announcement sending rate limit per institution and user.
        RateLimiter::for('announcements-send', fn (Request $request) => Limit::perMinute(10)->by(
            'announcements-send:'.$this->app->make(CurrentTenant::class)->institutionId()?->value.'|'.$request->user()?->id,
        ));

        // SPEC-020 POR-R07.5 (S-06): private PDF download rate limit per institution and guardian account.
        RateLimiter::for('portal-downloads', fn (Request $request) => Limit::perMinute(30)->by(
            'portal-downloads:'.$this->app->make(CurrentTenant::class)->institutionId()?->value.'|'.$request->user()?->id,
        ));

        // SPEC-021 AIA-NF01 (S-06): AI assistant generation rate limit per institution and account.
        RateLimiter::for('ai-generate', fn (Request $request) => Limit::perMinute(10)->by(
            'ai-generate:'.$this->app->make(CurrentTenant::class)->institutionId()?->value.'|'.$request->user()?->id,
        ));

        // SPEC-022 PAG-NF02 (S-06): guardian payment reports (10/min) and receipt/evidence downloads (30/min).
        RateLimiter::for('billing-reports', fn (Request $request) => Limit::perMinute(10)->by(
            'billing-reports:'.$this->app->make(CurrentTenant::class)->institutionId()?->value.'|'.$request->user()?->id,
        ));
        RateLimiter::for('billing-downloads', fn (Request $request) => Limit::perMinute(30)->by(
            'billing-downloads:'.$this->app->make(CurrentTenant::class)->institutionId()?->value.'|'.$request->user()?->id,
        ));
    }
}
