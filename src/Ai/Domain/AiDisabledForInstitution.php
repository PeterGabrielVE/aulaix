<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Thrown when an institution's AI assistant feature is disabled (AIA-R02.2).
 */
final class AiDisabledForInstitution extends BusinessRuleViolation
{
    public static function create(): self
    {
        return self::onField('ai', 'El asistente de IA no está habilitado para este plantel.');
    }
}
