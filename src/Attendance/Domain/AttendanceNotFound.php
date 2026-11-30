<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\ResourceNotFound;

final class AttendanceNotFound extends ResourceNotFound
{
    public static function session(): self
    {
        return new self('No se encontró la sesión de asistencia indicada.');
    }

    public static function record(): self
    {
        return new self('No se encontró el registro de asistencia indicado.');
    }

    public static function section(): self
    {
        return new self('No se encontró la sección indicada.');
    }

    public static function student(): self
    {
        return new self('No se encontró el estudiante indicado.');
    }
}
