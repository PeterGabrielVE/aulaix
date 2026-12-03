<?php

use AulaX\Platform\Domain\OperatorRole;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__, 2).'/Fixtures/Platform/platform_helpers.php';

/**
 * SPEC-021 AIA-R02.1, R02.5 (ADR 0010, ADR 0018): SuperAdmin with recent TOTP
 * updates an institution's AI enablement and monthly quota, audited in
 * platform_audit_entries; Support operators and stale TOTP sessions are denied.
 */
test('allows SuperAdmin with recent TOTP to update institution AI policy and audits the change', function () {
    $institution = tenant(['name' => 'Colegio IA Plataforma', 'subdomain' => 'ia-plat']);
    leaveTenant();

    // 1. Support operator can view AI usage figures on /planteles/{id}, but gets 403 on PUT /ia.
    signedInOperator('soporte-ia@aulaix.test', OperatorRole::Support);
    $this->get(adminUrl("/planteles/{$institution->id}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('usage.ai.enabled', true)
            ->where('usage.ai.monthlyQuota', 500)
            ->where('usage.ai.completed', 0));

    $this->put(adminUrl("/planteles/{$institution->id}/ia"), [
        'ai_enabled' => false,
        'ai_monthly_quota' => 0,
    ])->assertForbidden();

    // 2. SuperAdmin without recent TOTP is redirected to TOTP confirmation.
    $this->post(adminUrl('/logout'));
    signedInOperator('jefe-ia@aulaix.test', OperatorRole::SuperAdmin);
    $this->travel(11)->minutes();
    $this->get(adminUrl('/'));
    $this->from(adminUrl("/planteles/{$institution->id}"))
        ->put(adminUrl("/planteles/{$institution->id}/ia"), [
            'ai_enabled' => false,
            'ai_monthly_quota' => 100,
        ])->assertRedirect(adminUrl('/confirmar-codigo'));

    // 3. SuperAdmin with recent TOTP updates policy and writes platform audit log.
    $this->travelBack();
    $this->post(adminUrl('/logout'));
    signedInOperator('jefe-ia2@aulaix.test', OperatorRole::SuperAdmin);
    $this->from(adminUrl("/planteles/{$institution->id}"))
        ->put(adminUrl("/planteles/{$institution->id}/ia"), [
            'ai_enabled' => false,
            'ai_monthly_quota' => 150,
        ])
        ->assertRedirect(adminUrl("/planteles/{$institution->id}"))
        ->assertSessionHasNoErrors();

    $refreshed = Institution::query()->findOrFail($institution->id);
    expect($refreshed->ai_enabled)->toBeFalse()
        ->and($refreshed->ai_monthly_quota)->toBe(150)
        ->and(DB::table('platform_audit_entries')
            ->where('event_type', 'platform.institution.ai_policy_changed')
            ->where('subject_id', (string) $institution->id)
            ->exists())->toBeTrue();
});
