<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\ResourceNotFound;

final class NotificationNotFound extends ResourceNotFound
{
    public static function notification(): self
    {
        return new self('No se encontró la notificación indicada.');
    }

    public static function summons(): self
    {
        return new self('No se encontró la citación indicada.');
    }

    public static function student(): self
    {
        return new self('No se encontró el estudiante indicado.');
    }

    public static function section(): self
    {
        return new self('No se encontró la sección indicada.');
    }
}
