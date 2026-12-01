<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application;

use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Application\Port\NotificationPermissions;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\NotificationActorScope;
use AulaX\Notifications\Domain\NotificationScopePolicy;
use AulaX\Notifications\Domain\Summons;
use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Resolves the signed-in actor's scope and enforces NotificationScopePolicy
 * across Notifications use cases (constitution S-04, SPEC-019 NOT-R04.3,
 * R05.1 – R05.4, R06.2, R07.1).
 */
final readonly class NotificationAccess
{
    public function __construct(
        private NotificationPermissions $permissions,
        private AcademicScopeFacts $academic,
        private AudienceDirectory $audience,
        private NotificationScopePolicy $policy = new NotificationScopePolicy,
    ) {}

    /**
     * @throws AuthorizationDenied
     */
    public function requireAccountId(): int
    {
        $accountId = $this->permissions->currentAccountId();

        if ($accountId === null) {
            throw new AuthorizationDenied('Debes iniciar sesión para acceder a las notificaciones.');
        }

        return $accountId;
    }

    /**
     * @throws AuthorizationDenied
     */
    public function resolveActor(): NotificationActorScope
    {
        $accountId = $this->requireAccountId();
        $canCreateSummons = $this->permissions->canCreateSummons();
        $canSendAnnouncements = $this->permissions->canSendAnnouncements();
        $isInstitutionWide = $this->permissions->isInstitutionWide();
        $isCoordinator = $this->permissions->isCoordinator();

        $representedStudentIds = $this->audience->representedStudentIds($accountId);
        $isGuardian = $representedStudentIds !== [] || $this->audience->isGuardian($accountId);

        $coordinatedGrades = $isCoordinator ? $this->academic->coordinatedGrades($accountId) : [];
        $teacherSectionIds = ($canCreateSummons && ! $isInstitutionWide && ! $isCoordinator)
            ? $this->academic->teacherSectionIds($accountId)
            : [];

        return new NotificationActorScope(
            accountId: $accountId,
            canCreateSummons: $canCreateSummons,
            canSendAnnouncements: $canSendAnnouncements,
            isInstitutionWide: $isInstitutionWide,
            isCoordinator: $isCoordinator,
            isGuardian: $isGuardian,
            coordinatedGrades: $coordinatedGrades,
            teacherSectionIds: $teacherSectionIds,
            representedStudentIds: $representedStudentIds,
        );
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanAccessSummonsBoard(NotificationActorScope $actor): void
    {
        if (! $actor->canCreateSummons && ! $actor->isGuardian) {
            throw new AuthorizationDenied('No tienes permiso para acceder a las citaciones.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanCreateSummonsFor(
        NotificationActorScope $actor,
        int $sectionId,
        string $gradeCode,
    ): void {
        if (! $this->policy->canCreateSummonsFor($actor, $sectionId, $gradeCode)) {
            throw new AuthorizationDenied('No tienes permiso para crear citaciones para este estudiante.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanManageSummons(NotificationActorScope $actor, Summons $summons): void
    {
        if (! $this->policy->canManageSummons($actor, $summons)) {
            throw new AuthorizationDenied('No tienes permiso para gestionar esta citación.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanRespondAsGuardian(NotificationActorScope $actor, Summons $summons): void
    {
        if (! $this->policy->canRespondAsGuardian($actor, $summons)) {
            throw new AuthorizationDenied('Solo el representante vinculado al estudiante puede responder esta citación.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanViewAnnouncements(NotificationActorScope $actor): void
    {
        if (! $actor->canSendAnnouncements) {
            throw new AuthorizationDenied('No tienes permiso para gestionar comunicados.');
        }
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanSendAnnouncementTo(
        NotificationActorScope $actor,
        AnnouncementAudience $audience,
        ?string $resolvedSectionGradeCode = null,
    ): void {
        if (! $this->policy->canSendAnnouncementTo($actor, $audience, $resolvedSectionGradeCode)) {
            throw new AuthorizationDenied('No tienes permiso para enviar comunicados a esa audiencia.');
        }
    }

    public function policy(): NotificationScopePolicy
    {
        return $this->policy;
    }
}
