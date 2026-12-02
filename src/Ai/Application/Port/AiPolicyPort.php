<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Port;

use AulaX\Ai\Domain\AiPolicy;

/**
 * Reads the open institution's AI enablement and monthly quota (AIA-R02.1).
 */
interface AiPolicyPort
{
    public function forActiveInstitution(string $periodMonth): AiPolicy;
}
