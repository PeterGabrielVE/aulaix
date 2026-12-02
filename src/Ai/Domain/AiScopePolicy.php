<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Fine-grained authorization rules for SPEC-021 AI assistants (S-04,
 * AIA-R02.4, R05.1, R05.2, R07.1 – R07.3).
 */
final readonly class AiScopePolicy
{
    public const string PERMISSION_USE_AI = 'usar-asistente-ia';

    public const string PERMISSION_SEND_ANNOUNCEMENTS = 'enviar-comunicados';

    public const string PERMISSION_CREATE_SUMMONS = 'crear-citaciones';

    private const array FULL_SCOPE_ROLES = ['Administrador', 'Director'];

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $roles
     * @param  list<string>  $coordinatedGrades
     * @param  list<int>  $guidedSectionIds
     * @param  list<array{sectionId: int, subjectId: int}>  $teachingAssignments
     */
    public function __construct(
        private array $permissions,
        private array $roles,
        private array $coordinatedGrades = [],
        private array $guidedSectionIds = [],
        private array $teachingAssignments = [],
    ) {}

    public function assertCanUseAi(): void
    {
        if (! in_array(self::PERMISSION_USE_AI, $this->permissions, true)) {
            throw new AuthorizationDenied('No tienes permiso para usar el asistente de IA.');
        }
    }

    public function canViewInstitutionUsage(): bool
    {
        return $this->hasFullScope();
    }

    public function canDraftAnnouncements(): bool
    {
        return in_array(self::PERMISSION_USE_AI, $this->permissions, true)
            && in_array(self::PERMISSION_SEND_ANNOUNCEMENTS, $this->permissions, true);
    }

    public function canDraftSummons(): bool
    {
        return in_array(self::PERMISSION_USE_AI, $this->permissions, true)
            && in_array(self::PERMISSION_CREATE_SUMMONS, $this->permissions, true);
    }

    public function assertCanDraftAnnouncement(): void
    {
        $this->assertCanUseAi();

        if (! in_array(self::PERMISSION_SEND_ANNOUNCEMENTS, $this->permissions, true)) {
            throw new AuthorizationDenied('Necesitas permiso para enviar comunicados.');
        }
    }

    public function assertCanDraftSummons(): void
    {
        $this->assertCanUseAi();

        if (! in_array(self::PERMISSION_CREATE_SUMMONS, $this->permissions, true)) {
            throw new AuthorizationDenied('Necesitas permiso para crear citaciones.');
        }
    }

    /**
     * Descriptive reports (Inicial/Primaria) and section risk summaries require
     * full scope, coordination of the section's grade, or guiding that section.
     */
    public function canAccessSectionAsGuideOrManager(int $sectionId, string $gradeCode): bool
    {
        if ($this->hasFullScope()) {
            return true;
        }

        if (in_array($gradeCode, $this->coordinatedGrades, true)) {
            return true;
        }

        return in_array($sectionId, $this->guidedSectionIds, true);
    }

    public function assertCanAccessSectionAsGuideOrManager(int $sectionId, string $gradeCode): void
    {
        $this->assertCanUseAi();

        if (! $this->canAccessSectionAsGuideOrManager($sectionId, $gradeCode)) {
            throw new AuthorizationDenied('No tienes alcance sobre esa sección.');
        }
    }

    /**
     * Media General evaluation plans require full scope, coordination of the
     * section's grade, or teaching that exact subject in that section.
     */
    public function canAccessSectionSubject(int $sectionId, string $gradeCode, int $subjectId): bool
    {
        if ($this->hasFullScope()) {
            return true;
        }

        if (in_array($gradeCode, $this->coordinatedGrades, true)) {
            return true;
        }

        foreach ($this->teachingAssignments as $assignment) {
            if ($assignment['sectionId'] === $sectionId && $assignment['subjectId'] === $subjectId) {
                return true;
            }
        }

        return false;
    }

    public function assertCanAccessSectionSubject(int $sectionId, string $gradeCode, int $subjectId): void
    {
        $this->assertCanUseAi();

        if (! $this->canAccessSectionSubject($sectionId, $gradeCode, $subjectId)) {
            throw new AuthorizationDenied('No tienes alcance sobre esa materia en esa sección.');
        }
    }

    public function hasFullScope(): bool
    {
        return array_intersect(self::FULL_SCOPE_ROLES, $this->roles) !== [];
    }
}
