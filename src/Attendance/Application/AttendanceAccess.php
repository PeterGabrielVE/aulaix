<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application;

use AulaX\Attendance\Application\Port\AttendancePermissions;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Domain\AttendanceActorScope;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceScopePolicy;
use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Resolves the signed-in actor's AttendanceActorScope and enforces
 * AttendanceScopePolicy across Attendance use cases (constitution S-04,
 * SPEC-018 ASI-R04.1, R08.1 – R08.5).
 */
final readonly class AttendanceAccess
{
    public function __construct(
        private AttendancePermissions $permissions,
        private StructureFacts $structure,
        private AttendanceScopePolicy $policy = new AttendanceScopePolicy,
    ) {}

    /**
     * @throws AuthorizationDenied
     */
    public function resolveActor(): AttendanceActorScope
    {
        $accountId = $this->permissions->currentAccountId();
        $canRecord = $this->permissions->canRecord();
        $canManage = $this->permissions->canManage();

        if ($accountId === null || (! $canRecord && ! $canManage)) {
            throw new AuthorizationDenied('No tienes permiso para acceder a la asistencia.');
        }

        $isInstitutionWide = $this->permissions->isInstitutionWide();
        $isCoordinator = $this->permissions->isCoordinator();

        $coordinatedGrades = $isCoordinator ? $this->structure->coordinatedGrades($accountId) : [];
        $guidedSectionIds = [];
        $taughtAssignments = [];

        if (! $isInstitutionWide && ! $isCoordinator) {
            $assignments = $this->structure->teacherAssignments($accountId);
            $guidedSectionIds = $assignments['guidedSectionIds'];
            $taughtAssignments = $assignments['taughtAssignments'];
        }

        return new AttendanceActorScope(
            accountId: $accountId,
            canRecord: $canRecord,
            canManage: $canManage,
            isInstitutionWide: $isInstitutionWide,
            isCoordinator: $isCoordinator,
            coordinatedGrades: $coordinatedGrades,
            guidedSectionIds: $guidedSectionIds,
            taughtAssignments: $taughtAssignments,
        );
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanRecordIn(
        AttendanceActorScope $actor,
        int $sectionId,
        string $gradeCode,
        AttendanceMode $mode,
        ?int $subjectId,
    ): void {
        if (! $this->policy->canRecordIn($actor, $sectionId, $gradeCode, $mode, $subjectId)) {
            throw new AuthorizationDenied('No tienes permiso para registrar asistencia en esa sección o materia.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanViewSheet(
        AttendanceActorScope $actor,
        int $sectionId,
        string $gradeCode,
        AttendanceMode $mode,
        ?int $subjectId,
    ): void {
        if (! $this->policy->canViewSheet($actor, $sectionId, $gradeCode, $mode, $subjectId)) {
            throw new AuthorizationDenied('No tienes permiso para consultar la planilla de esa sección o materia.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanEditClosedTerm(AttendanceActorScope $actor, string $gradeCode): void
    {
        if (! $this->policy->canEditClosedTerm($actor, $gradeCode)) {
            throw new AuthorizationDenied('Solo un gestor de asistencia autorizado puede modificar un lapso cerrado.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanManageInGrade(AttendanceActorScope $actor, string $gradeCode): void
    {
        if (! $this->policy->canManageInGrade($actor, $gradeCode)) {
            throw new AuthorizationDenied('No tienes permiso para gestionar justificaciones en ese grado.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanViewSection(
        AttendanceActorScope $actor,
        int $sectionId,
        string $gradeCode,
        AttendanceMode $mode,
    ): void {
        if (! $this->policy->canViewSection($actor, $sectionId, $gradeCode, $mode)) {
            throw new AuthorizationDenied('No tienes permiso para consultar la asistencia de esa sección.');
        }
    }

    public function policy(): AttendanceScopePolicy
    {
        return $this->policy;
    }
}
