<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure;

use AulaX\Attendance\Application\Port\AttendancePermissions;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Factory as Auth;

/**
 * Resolves `registrar-asistencia` and `gestionar-asistencia` via Laravel's Gate
 * and classifies the actor's role scope (SPEC-018 ASI-R08.1 – R08.5, S-04).
 */
final readonly class GateAttendancePermissions implements AttendancePermissions
{
    private const string RECORD = 'registrar-asistencia';

    private const string MANAGE = 'gestionar-asistencia';

    private const string MANAGE_STUDENTS = 'gestionar-estudiantes';

    public function __construct(
        private Gate $gate,
        private Auth $auth,
    ) {}

    public function currentAccountId(): ?int
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (int) $id;
    }

    public function canRecord(): bool
    {
        return $this->gate->allows(self::RECORD);
    }

    public function canManage(): bool
    {
        return $this->gate->allows(self::MANAGE);
    }

    public function isInstitutionWide(): bool
    {
        if (! $this->canRecord() && ! $this->canManage()) {
            return false;
        }

        // Administrador and Director carry gestionar-estudiantes -> institution-wide scope.
        if ($this->gate->allows(self::MANAGE_STUDENTS)) {
            return true;
        }

        $user = $this->auth->guard()->user();

        if ($user === null || ! method_exists($user, 'hasRole')) {
            return false;
        }

        return $user->hasRole('Administrador') || $user->hasRole('Director');
    }

    public function isCoordinator(): bool
    {
        if ($this->isInstitutionWide()) {
            return false;
        }

        $user = $this->auth->guard()->user();

        return $user !== null && method_exists($user, 'hasRole') && $user->hasRole('Coordinador');
    }
}
