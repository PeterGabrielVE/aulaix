<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure;

use AulaX\Notifications\Application\Port\NotificationPermissions;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Factory as Auth;

final readonly class GateNotificationPermissions implements NotificationPermissions
{
    private const string CREATE_SUMMONS = 'crear-citaciones';

    private const string SEND_ANNOUNCEMENTS = 'enviar-comunicados';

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

    public function canCreateSummons(): bool
    {
        return $this->gate->allows(self::CREATE_SUMMONS);
    }

    public function canSendAnnouncements(): bool
    {
        return $this->gate->allows(self::SEND_ANNOUNCEMENTS);
    }

    public function isInstitutionWide(): bool
    {
        if ($this->gate->allows(self::MANAGE_STUDENTS)) {
            return true;
        }

        $user = $this->auth->guard()->user();

        return $user !== null
            && method_exists($user, 'hasRole')
            && ($user->hasRole('Administrador') || $user->hasRole('Director'));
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
