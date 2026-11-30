<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

/**
 * Resolves the signed-in actor's permissions and role classification
 * (SPEC-018 ASI-R08.1 – R08.5, S-04).
 */
interface AttendancePermissions
{
    public function currentAccountId(): ?int;

    public function canRecord(): bool;

    public function canManage(): bool;

    /**
     * True for Administrador / Director (full institution scope).
     */
    public function isInstitutionWide(): bool;

    /**
     * True when the actor holds Coordinador without full institution scope.
     */
    public function isCoordinator(): bool;
}
