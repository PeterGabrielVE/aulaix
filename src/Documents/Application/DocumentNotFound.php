<?php

declare(strict_types=1);

namespace AulaX\Documents\Application;

use AulaX\Shared\Domain\NotFound;

/**
 * Thrown when a document, student or section does not exist in the open
 * institution or falls outside a Coordinator's coordinated grades (DOC-R08.3,
 * R10.3).
 */
final class DocumentNotFound extends NotFound
{
    public static function create(string $message = 'Ese documento no existe.'): self
    {
        return new self($message);
    }
}
