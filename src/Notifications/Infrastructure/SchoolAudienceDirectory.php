<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure;

use AulaX\AcademicCalendar\Application\SchoolYearLookup;
use AulaX\AcademicStructure\Application\Grades\GradesQuery;
use AulaX\AcademicStructure\Application\Grades\GradeView;
use AulaX\AcademicStructure\Application\SectionsOfYear\SectionsOfYearQuery;
use AulaX\AcademicStructure\Application\ShowStructure\ShowStructureQuery;
use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;
use AulaX\IdentityAccess\Application\Members\ActiveMembersByRoleQuery;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Students\Application\GuardianContacts\StudentGuardianContactsQuery;
use AulaX\Students\Application\GuardianPortal\GuardianStudentsQuery;
use AulaX\Students\Application\GuardianPortal\IsGuardianQuery;
use AulaX\Students\Application\StudentDirectory;

/**
 * Resolves notification recipients strictly through public Application APIs
 * of IdentityAccess, Students, Enrollment and AcademicStructure (A-06).
 */
final readonly class SchoolAudienceDirectory implements AudienceDirectory
{
    public function __construct(
        private ActiveMembersByRoleQuery $membersByRole,
        private StudentGuardianContactsQuery $guardianContacts,
        private IsGuardianQuery $isGuardian,
        private GuardianStudentsQuery $guardianStudents,
        private StudentDirectory $students,
        private SectionEnrollmentsOnDateQuery $enrollments,
        private SchoolYearLookup $years,
        private SectionsOfYearQuery $sections,
        private GradesQuery $grades,
        private ShowStructureQuery $structure,
    ) {}

    public function activeStaffByRoles(array $roles): array
    {
        return array_map(
            fn (array $m) => ['accountId' => $m['accountId'], 'email' => $m['email'], 'name' => $m['name']],
            ($this->membersByRole)($roles),
        );
    }

    public function staffByAccountIds(array $accountIds): array
    {
        $mapped = [];

        foreach ($this->membersByRole->byAccountIds($accountIds) as $member) {
            $mapped[$member['accountId']] = [
                'accountId' => $member['accountId'],
                'email' => $member['email'],
                'name' => $member['name'],
            ];
        }

        return $mapped;
    }

    public function guardiansOfStudents(array $studentIds, bool $onlyLegal = false): array
    {
        $byStudent = $this->guardianContacts->forStudents($studentIds, $onlyLegal);
        $accountIds = [];
        $raw = [];

        foreach ($byStudent as $contacts) {
            foreach ($contacts as $contact) {
                $raw[] = $contact;

                if ($contact['email'] === null && $contact['accountId'] !== null) {
                    $accountIds[] = $contact['accountId'];
                }
            }
        }

        $accountEmails = [];

        if ($accountIds !== []) {
            foreach ($this->membersByRole->byAccountIds($accountIds) as $member) {
                $accountEmails[$member['accountId']] = $member['email'];
            }
        }

        return array_map(fn (array $contact) => [
            'accountId' => $contact['accountId'],
            'email' => $contact['email'] ?? ($contact['accountId'] !== null ? ($accountEmails[$contact['accountId']] ?? null) : null),
            'name' => $contact['name'],
        ], $raw);
    }

    public function coordinatorsForGradeOrLeadership(int $schoolYearId, string $gradeCode): array
    {
        $coordinatorIds = [];

        try {
            $structureView = ($this->structure)($schoolYearId);
            $gradeLevel = null;

            foreach (($this->grades)() as $grade) {
                if ($grade->code === $gradeCode) {
                    $gradeLevel = $grade->level;
                    break;
                }
            }

            foreach ($structureView->coordinators as $coord) {
                $matchesGrade = in_array($gradeCode, $coord['grades'], true);
                $matchesLevel = $coord['grades'] === [] && $gradeLevel !== null && $coord['level'] === $gradeLevel;

                if ($matchesGrade || $matchesLevel) {
                    $coordinatorIds[] = (int) $coord['accountId'];
                }
            }
        } catch (AuthorizationDenied) {
            // Fallback when triggered by a Teacher who cannot view full structure.
            $coordinatorIds = [];
        }

        if ($coordinatorIds !== []) {
            return array_values($this->staffByAccountIds($coordinatorIds));
        }

        // Fallback to active Coordinators / Directors / Administrators.
        $coordinators = $this->activeStaffByRoles(['Coordinador']);

        if ($coordinators !== []) {
            return $coordinators;
        }

        return $this->activeStaffByRoles(['Director', 'Administrador']);
    }

    public function recipientsForAnnouncement(AnnouncementAudience $audience): array
    {
        $recipients = [];
        $includeTeachers = in_array($audience->targetRoles, [AnnouncementAudience::ROLES_TEACHERS, AnnouncementAudience::ROLES_BOTH], true);
        $includeGuardians = in_array($audience->targetRoles, [AnnouncementAudience::ROLES_GUARDIANS, AnnouncementAudience::ROLES_BOTH], true);

        if ($audience->type === AnnouncementAudience::TYPE_INSTITUTION) {
            if ($includeTeachers) {
                $recipients = [...$recipients, ...$this->activeStaffByRoles(['Docente', 'Coordinador'])];
            }

            if ($includeGuardians) {
                $yearId = $this->years->activeYear();
                $studentIds = [];

                if ($yearId !== null) {
                    foreach (($this->sections)($yearId) as $section) {
                        $studentIds = [...$studentIds, ...$this->enrollments->studentIdsInSection($yearId, $section->id)];
                    }
                }

                $recipients = [...$recipients, ...$this->guardiansOfStudents($studentIds), ...$this->activeStaffByRoles(['Representante'])];
            }

            return $recipients;
        }

        $yearId = $this->years->activeYear();

        if ($yearId === null) {
            return [];
        }

        if ($audience->type === AnnouncementAudience::TYPE_SECTION && $audience->sectionId !== null) {
            $targetSectionIds = [$audience->sectionId];
        } else {
            $gradesByCode = array_column(
                array_map(fn (GradeView $grade) => [$grade->code, $grade], ($this->grades)()),
                1,
                0,
            );

            $targetSectionIds = [];

            foreach (($this->sections)($yearId) as $section) {
                $grade = $gradesByCode[$section->grade] ?? null;

                if ($grade === null) {
                    continue;
                }

                $matches = match ($audience->type) {
                    AnnouncementAudience::TYPE_LEVEL => $grade->level === $audience->level,
                    AnnouncementAudience::TYPE_GRADE => $grade->code === $audience->grade,
                    default => false,
                };

                if ($matches) {
                    $targetSectionIds[] = $section->id;
                }
            }
        }

        if ($includeGuardians && $targetSectionIds !== []) {
            $studentIds = [];

            foreach ($targetSectionIds as $sectionId) {
                $studentIds = [...$studentIds, ...$this->enrollments->studentIdsInSection($yearId, $sectionId)];
            }

            $recipients = [...$recipients, ...$this->guardiansOfStudents($studentIds)];
        }

        if ($includeTeachers && $targetSectionIds !== []) {
            $teacherAccountIds = [];

            try {
                $structureView = ($this->structure)($yearId);
                $targetSet = array_flip($targetSectionIds);

                foreach ($structureView->sections as $sectionView) {
                    if (! isset($targetSet[$sectionView->id])) {
                        continue;
                    }

                    if ($sectionView->guideAccountId !== null) {
                        $teacherAccountIds[] = $sectionView->guideAccountId;
                    }

                    foreach ($sectionView->teachers as $teacherAccountId) {
                        $teacherAccountIds[] = (int) $teacherAccountId;
                    }
                }
            } catch (AuthorizationDenied) {
                $teacherAccountIds = [];
            }

            $recipients = [...$recipients, ...array_values($this->staffByAccountIds($teacherAccountIds))];
        }

        return $recipients;
    }

    public function isGuardian(int $accountId): bool
    {
        return ($this->isGuardian)($accountId);
    }

    public function representedStudentIds(int $accountId): array
    {
        if (! $this->isGuardian($accountId)) {
            return [];
        }

        try {
            return array_values(array_map(
                fn ($item) => $item->id,
                ($this->guardianStudents)($accountId),
            ));
        } catch (AuthorizationDenied) {
            return [];
        }
    }

    public function studentIdentities(array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $mapped = [];

        foreach ($this->students->enrollable($ids) as $student) {
            $mapped[$student->id] = [
                'id' => $student->id,
                'fullName' => $student->fullName,
                'identification' => $student->identification,
            ];
        }

        return $mapped;
    }
}
