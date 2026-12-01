<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

/**
 * Fine-grained authorization rules for summons and announcements
 * (constitution S-04, SPEC-019 NOT-R04.3, R05.1 – R05.4, R06.2).
 */
final readonly class NotificationScopePolicy
{
    public function canCreateSummonsFor(
        NotificationActorScope $actor,
        int $sectionId,
        string $gradeCode,
    ): bool {
        if (! $actor->canCreateSummons) {
            return false;
        }

        if ($actor->isInstitutionWide) {
            return true;
        }

        if ($actor->isCoordinator) {
            return $actor->coordinatesGrade($gradeCode);
        }

        return $actor->teachesOrGuidesSection($sectionId);
    }

    public function canManageSummons(NotificationActorScope $actor, Summons $summons): bool
    {
        if (! $actor->canCreateSummons) {
            return false;
        }

        if ($actor->isInstitutionWide) {
            return true;
        }

        if ($actor->isCoordinator) {
            return $actor->coordinatesGrade($summons->gradeCode());
        }

        return $summons->createdBy() === $actor->accountId
            || $actor->teachesOrGuidesSection($summons->sectionId());
    }

    public function canRespondAsGuardian(NotificationActorScope $actor, Summons $summons): bool
    {
        return $actor->isGuardian && $actor->representsStudent($summons->studentId());
    }

    public function canViewSummons(NotificationActorScope $actor, Summons $summons): bool
    {
        return $this->canManageSummons($actor, $summons)
            || $this->canRespondAsGuardian($actor, $summons);
    }

    public function canSendAnnouncementTo(
        NotificationActorScope $actor,
        AnnouncementAudience $audience,
        ?string $resolvedSectionGradeCode = null,
    ): bool {
        if (! $actor->canSendAnnouncements) {
            return false;
        }

        if ($actor->isInstitutionWide) {
            return true;
        }

        if ($actor->isCoordinator) {
            if ($audience->type === AnnouncementAudience::TYPE_GRADE && $audience->grade !== null) {
                return $actor->coordinatesGrade($audience->grade);
            }

            if ($audience->type === AnnouncementAudience::TYPE_SECTION && $resolvedSectionGradeCode !== null) {
                return $actor->coordinatesGrade($resolvedSectionGradeCode);
            }

            return false;
        }

        // Individual non-coordinator member granted enviar-comunicados person-by-person.
        return true;
    }
}
