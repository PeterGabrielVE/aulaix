<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Port;

use AulaX\Ai\Domain\AiScopePolicy;

/**
 * Resolves the signed-in account's AI permissions and academic scope (S-04).
 */
interface AiAccess
{
    public function policyFor(int $accountId): AiScopePolicy;
}
