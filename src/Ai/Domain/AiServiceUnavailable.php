<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

use AulaX\Shared\Domain\DomainException;

/**
 * Thrown when the decoupled AI microservice or upstream LLM provider is
 * unreachable, timed out, or returns an invalid payload (AIA-R08.1).
 * Mapped to HTTP 503 in bootstrap/app.php without deducting quota.
 */
final class AiServiceUnavailable extends DomainException
{
    public static function create(string $message = 'El asistente de IA no está disponible en este momento. Puedes continuar trabajando con normalidad e intentarlo más tarde.'): self
    {
        return new self($message);
    }
}
