<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

/**
 * Execution outcome recorded in ai_usage_logs (AIA-R02.3).
 * Only Completed entries count against the institution's monthly quota.
 */
enum AiUsageStatus: string
{
    case Completed = 'completed';
    case Failed = 'failed';
    case Blocked = 'blocked';
}
