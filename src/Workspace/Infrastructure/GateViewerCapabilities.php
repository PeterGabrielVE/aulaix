<?php

declare(strict_types=1);

namespace AulaX\Workspace\Infrastructure;

use AulaX\IdentityAccess\Application\Members\MembershipContextQuery;
use AulaX\Students\Application\GuardianPortal\IsGuardianQuery;
use AulaX\Tenancy\Application\InstitutionSettings\InstitutionSettingsQuery;
use AulaX\Workspace\Application\Port\ViewerCapabilities;
use AulaX\Workspace\Application\Viewer;
use AulaX\Workspace\Domain\Capabilities;
use Illuminate\Contracts\Auth\Access\Gate;

/**
 * Permissions from Laravel's gate, which knows the signed-in person's
 * permissions in the open institution (its permission team); roles from
 * IdentityAccess and the guardian link from Students (A-06). Bound per
 * request: the layout and the home screen ask once.
 */
final class GateViewerCapabilities implements ViewerCapabilities
{
    /**
     * IdentityAccess's Permission cases the menu and the home screen ask
     * about; its domain is not reachable from here (A-06).
     */
    private const array PERMISSIONS = [
        'gestionar-calendario',
        'ver-estructura',
        'ver-estudiantes',
        'gestionar-estudiantes',
        'gestionar-calificaciones',
        'registrar-asistencia',
        'gestionar-asistencia',
        'usar-asistente-ia',
        'emitir-documentos',
        'crear-citaciones',
        'enviar-comunicados',
        'ver-pagos',
        'gestionar-pagos',
        'ver-plantel',
        'gestionar-plantel',
        'gestionar-usuarios',
        'ver-bitacora',
    ];

    /** @var array<int, Viewer> */
    private array $viewers = [];

    public function __construct(
        private readonly Gate $gate,
        private readonly MembershipContextQuery $memberships,
        private readonly IsGuardianQuery $isGuardian,
        private readonly InstitutionSettingsQuery $institutionSettings,
    ) {}

    public function of(int $accountId): Viewer
    {
        return $this->viewers[$accountId] ??= $this->load($accountId);
    }

    private function load(int $accountId): Viewer
    {
        $membership = ($this->memberships)($accountId);
        $institutionType = ($this->institutionSettings)()->type;

        return new Viewer(
            new Capabilities(
                array_values(array_filter(self::PERMISSIONS, fn (string $permission) => $this->gate->allows($permission))),
                $membership->roles,
                $membership->primaryRole,
                ($this->isGuardian)($accountId),
                in_array($institutionType, ['privada', 'subvencionada'], true),
            ),
            $membership->activeInstitutions,
        );
    }
}
