<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

/**
 * Snapshot of the signed-in actor's permissions and scope evaluated by
 * NotificationScopePolicy (SPEC-019 NOT-R04.3, R05.1, R05.2, R06.2, R07.1).
 */
final readonly class NotificationActorScope
{
    /**
     * @param  list<string>  $coordinatedGrades
     * @param  list<int>  $teacherSectionIds  Sections guided or taught by the actor.
     * @param  list<int>  $representedStudentIds  Students where actor is a linked guardian.
     */
    public function __construct(
        public int $accountId,
        public bool $canCreateSummons,
        public bool $canSendAnnouncements,
        public bool $isInstitutionWide,
        public bool $isCoordinator,
        public bool $isGuardian,
        public array $coordinatedGrades = [],
        public array $teacherSectionIds = [],
        public array $representedStudentIds = [],
    ) {}

    public function coordinatesGrade(string $gradeCode): bool
    {
        return in_array($gradeCode, $this->coordinatedGrades, true);
    }

    public function teachesOrGuidesSection(int $sectionId): bool
    {
        return in_array($sectionId, $this->teacherSectionIds, true);
    }

    public function representsStudent(int $studentId): bool
    {
        return in_array($studentId, $this->representedStudentIds, true);
    }
}
