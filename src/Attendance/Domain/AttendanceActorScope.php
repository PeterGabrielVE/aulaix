<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

/**
 * Snapshot of the signed-in actor's permissions and academic scope evaluated
 * by AttendanceScopePolicy (SPEC-018 ASI-R08.1 – R08.5).
 */
final readonly class AttendanceActorScope
{
    /**
     * @param  list<string>  $coordinatedGrades  Grade codes when actor is a Coordinator.
     * @param  list<int>  $guidedSectionIds  Section IDs where actor is homeroom guide.
     * @param  list<array{sectionId: int, subjectId: int}>  $taughtAssignments  Section + subject pairs taught by actor.
     */
    public function __construct(
        public int $accountId,
        public bool $canRecord,
        public bool $canManage,
        public bool $isInstitutionWide,
        public bool $isCoordinator,
        public array $coordinatedGrades = [],
        public array $guidedSectionIds = [],
        public array $taughtAssignments = [],
    ) {}

    public function hasAnyAttendanceAccess(): bool
    {
        return $this->canRecord || $this->canManage;
    }

    public function guidesSection(int $sectionId): bool
    {
        return in_array($sectionId, $this->guidedSectionIds, true);
    }

    public function teaches(int $sectionId, int $subjectId): bool
    {
        foreach ($this->taughtAssignments as $assignment) {
            if ($assignment['sectionId'] === $sectionId && $assignment['subjectId'] === $subjectId) {
                return true;
            }
        }

        return false;
    }

    public function teachesAnyInSection(int $sectionId): bool
    {
        foreach ($this->taughtAssignments as $assignment) {
            if ($assignment['sectionId'] === $sectionId) {
                return true;
            }
        }

        return false;
    }

    public function coordinatesGrade(string $gradeCode): bool
    {
        return in_array($gradeCode, $this->coordinatedGrades, true);
    }
}
