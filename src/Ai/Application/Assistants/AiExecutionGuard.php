<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Application\Port\AiPromptGateway;
use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Ai\Domain\AiDisabledForInstitution;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\AiQuotaExceeded;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Ai\Domain\AiUsageEntry;
use AulaX\Ai\Domain\AiUsageStatus;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use AulaX\Ai\Domain\Pseudonymizer;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Shared\Domain\Clock;

/**
 * Centralizes quota/enablement enforcement, mandatory pseudonymization,
 * resilient provider invocation and PII-free usage logging (ADR 0018,
 * AIA-R01, AIA-R02.2, AIA-R02.3, AIA-R08.1, AIA-NF03).
 */
final readonly class AiExecutionGuard
{
    public const string HUMAN_REVIEW_NOTICE = 'Sugerencia generada por IA — revísala y edítala antes de guardar o enviar.';

    public function __construct(
        private AiPolicyPort $policies,
        private AiUsageRepository $usage,
        private AiPromptGateway $gateway,
        private Clock $clock,
        private Pseudonymizer $pseudonymizer = new Pseudonymizer,
    ) {}

    /**
     * @return array{text: string, remainingQuota: int}
     *
     * @throws AiDisabledForInstitution
     * @throws AiQuotaExceeded
     * @throws AiServiceUnavailable
     */
    public function execute(
        int $accountId,
        AiFeature $feature,
        string $systemInstruction,
        string $userPrompt,
        PseudonymMap $map,
        int $maxOutputChars,
        string $responseFormat = PseudonymizedPrompt::FORMAT_TEXT,
    ): array {
        $now = $this->clock->now();
        $periodMonth = $now->format('Y-m');
        $policy = $this->policies->forActiveInstitution($periodMonth);
        $completedBefore = $this->usage->countCompletedInMonth($periodMonth);

        try {
            $policy->assertCanConsume($completedBefore);
        } catch (AiDisabledForInstitution|AiQuotaExceeded $blocked) {
            $this->usage->record(new AiUsageEntry(
                accountId: $accountId,
                feature: $feature,
                periodMonth: $periodMonth,
                status: AiUsageStatus::Blocked,
                provider: 'none',
                model: null,
                inputTokens: 0,
                outputTokens: 0,
                latencyMs: 0,
                createdAt: $now,
            ));

            throw $blocked;
        }

        // Mandatory sealing BEFORE calling the outbound gateway (ADR 0018).
        $sealed = $this->pseudonymizer->seal(
            feature: $feature,
            systemInstruction: $systemInstruction,
            userPrompt: $userPrompt,
            map: $map,
            maxOutputChars: $maxOutputChars,
            responseFormat: $responseFormat,
        );

        try {
            $result = $this->gateway->generate($sealed);
        } catch (AiServiceUnavailable $unavailable) {
            // Failed calls are logged for observability but NEVER count against monthly quota (AIA-R02.3, R08.1).
            $this->usage->record(new AiUsageEntry(
                accountId: $accountId,
                feature: $feature,
                periodMonth: $periodMonth,
                status: AiUsageStatus::Failed,
                provider: 'ai-service',
                model: null,
                inputTokens: 0,
                outputTokens: 0,
                latencyMs: 0,
                createdAt: $this->clock->now(),
            ));

            throw $unavailable;
        }

        $this->usage->record(new AiUsageEntry(
            accountId: $accountId,
            feature: $feature,
            periodMonth: $periodMonth,
            status: AiUsageStatus::Completed,
            provider: $result->provider,
            model: $result->model,
            inputTokens: $result->inputTokens,
            outputTokens: $result->outputTokens,
            latencyMs: $result->latencyMs,
            createdAt: $this->clock->now(),
        ));

        return [
            'text' => $this->pseudonymizer->restore($result->text, $map),
            'remainingQuota' => $policy->remaining($completedBefore + 1),
        ];
    }
}
