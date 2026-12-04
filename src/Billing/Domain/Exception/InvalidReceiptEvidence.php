<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain\Exception;

use AulaX\Shared\Domain\BusinessRuleViolation;

final class InvalidReceiptEvidence extends BusinessRuleViolation
{
    public static function create(string $message = 'El comprobante debe ser una imagen PNG, JPEG, WEBP o un archivo PDF válido de hasta 5 MB.'): self
    {
        return self::onField('evidence', $message);
    }
}

