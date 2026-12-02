<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Thrown when the institution has reached its monthly AI request quota (AIA-R02.2).
 */
final class AiQuotaExceeded extends BusinessRuleViolation
{
    public static function forMonth(string $periodMonth, int $quota): self
    {
        return self::onField(
            'ai',
            "El plantel alcanzó su cuota mensual de {$quota} solicitudes del asistente de IA para {$periodMonth}.",
        );
    }
}
