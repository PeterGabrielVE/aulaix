<?php

use AulaX\Ai\Application\Assistants\AiExecutionGuard;
use AulaX\Ai\Application\DTO\AiGenerationResult;
use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Application\Port\AiPromptGateway;
use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\AiQuotaExceeded;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Platform\Application\Port\InstitutionUsage;
use AulaX\Tenancy\Application\TenantActivator;
use AulaX\Tenancy\Application\TenantContext;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionMapper;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-021 AIA-R08.2 (ADR 0011, ADR 0018): AI usage logs and monthly quotas are
 * strictly isolated per institution under committed PostgreSQL RLS — both on
 * direct PostgreSQL and PgBouncer transaction pooling — and never leak across
 * institutions or outside a tenant transaction.
 */
test('isolates AI monthly quotas and usage logs across institutions under PostgreSQL and PgBouncer', function () {
    $north = Institution::factory()->create([
        'subdomain' => 'ai-iso-norte',
        'name' => 'Colegio IA Norte',
        'ai_enabled' => true,
        'ai_monthly_quota' => 2,
    ]);
    $south = Institution::factory()->create([
        'subdomain' => 'ai-iso-sur',
        'name' => 'Colegio IA Sur',
        'ai_enabled' => true,
        'ai_monthly_quota' => 5,
    ]);
    $northCtx = TenantContext::of(InstitutionMapper::toDomain($north));
    $southCtx = TenantContext::of(InstitutionMapper::toDomain($south));

    $accountId = DB::table('users')->insertGetId([
        'name' => 'Docente Multi-Plantel IA',
        'email' => 'docente-ai-iso@example.com',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app()->instance(AiPromptGateway::class, new class implements AiPromptGateway
    {
        public function generate(PseudonymizedPrompt $prompt): AiGenerationResult
        {
            return new AiGenerationResult('Borrador verificado sin PII.', 'gemini', 'gemini-2.5-flash', 45, 25, 18);
        }
    });

    $activator = app(TenantActivator::class);
    $guard = app(AiExecutionGuard::class);
    $usageRepo = app(AiUsageRepository::class);
    $policyPort = app(AiPolicyPort::class);
    $periodMonth = now()->format('Y-m');

    // 1. Exhaust North's monthly quota (2 completed requests) and trigger 1 blocked attempt.
    $activator->within($northCtx, function () use ($guard, $accountId): void {
        $guard->execute($accountId, AiFeature::SummonsDraft, 'sys', 'prompt norte 1', new PseudonymMap, 500);
        $guard->execute($accountId, AiFeature::AnnouncementDraft, 'sys', 'prompt norte 2', new PseudonymMap, 500);

        expect(fn () => $guard->execute($accountId, AiFeature::SummonsDraft, 'sys', 'prompt norte 3', new PseudonymMap, 500))
            ->toThrow(AiQuotaExceeded::class);
    });

    // 2. Outside any tenant transaction, RLS exposes zero ai_usage_logs rows.
    expect(DB::table('ai_usage_logs')->count())->toBe(0);

    // 3. South starts completely clean (0 completed), sees only its own policy (quota = 5) and succeeds.
    $activator->within($southCtx, function () use ($guard, $usageRepo, $policyPort, $accountId, $periodMonth): void {
        $policy = $policyPort->forActiveInstitution($periodMonth);

        expect($policy->monthlyQuota)->toBe(5)
            ->and($usageRepo->countCompletedInMonth($periodMonth))->toBe(0);

        $outcome = $guard->execute($accountId, AiFeature::SectionRiskSummary, 'sys', 'prompt sur 1', new PseudonymMap, 500);

        expect($outcome['remainingQuota'])->toBe(4)
            ->and($usageRepo->countCompletedInMonth($periodMonth))->toBe(1)
            ->and($usageRepo->summaryForMonth($periodMonth)['blocked'])->toBe(0);
    });

    // 4. Returning to North still sees strictly North's 2 completed + 1 blocked (zero leakage from South).
    $activator->within($northCtx, function () use ($usageRepo, $policyPort, $periodMonth): void {
        $policy = $policyPort->forActiveInstitution($periodMonth);
        $summary = $usageRepo->summaryForMonth($periodMonth);

        expect($policy->monthlyQuota)->toBe(2)
            ->and($summary['completed'])->toBe(2)
            ->and($summary['blocked'])->toBe(1)
            ->and($summary['byFeature'])->toBe([
                'announcement_draft' => 1,
                'summons_draft' => 1,
            ]);
    });

    // 5. Platform aggregate reader reports isolated figures per institution without leaking across tenants.
    /** @var InstitutionUsage $platformUsage */
    $platformUsage = app(InstitutionUsage::class);
    $northUsage = $platformUsage->of($north->id);
    $southUsage = $platformUsage->of($south->id);

    expect($northUsage['ai']['monthlyQuota'])->toBe(2)
        ->and($northUsage['ai']['completed'])->toBe(2)
        ->and($northUsage['ai']['blocked'])->toBe(1)
        ->and($southUsage['ai']['monthlyQuota'])->toBe(5)
        ->and($southUsage['ai']['completed'])->toBe(1)
        ->and($southUsage['ai']['blocked'])->toBe(0)
        ->and(DB::table('ai_usage_logs')->count())->toBe(0);
});
