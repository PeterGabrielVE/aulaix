<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Port;

use AulaX\Ai\Application\DTO\AiGenerationResult;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Ai\Domain\PseudonymizedPrompt;

/**
 * Outbound gateway to the decoupled AI microservice (ADR 0018, AIA-NF02).
 * Accepts ONLY PseudonymizedPrompt so raw PII can never be transmitted.
 */
interface AiPromptGateway
{
    /**
     * @throws AiServiceUnavailable
     */
    public function generate(PseudonymizedPrompt $prompt): AiGenerationResult;
}
