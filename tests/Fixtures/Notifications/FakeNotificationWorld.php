<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Notifications\Application\Port\AttendanceRiskFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\AnnouncementAudience;

final class FakeNotificationWorld implements AcademicScopeFacts, AttendanceRiskFacts, AudienceDirectory
{
    public ?int $activeYearId = 1;

    /** @var list<array{id: int, gradeCode: string, gradeName: string, level: string, letter: string}> */
    public array $sections = [];

    /** @var array<int, array{schoolYearId: int, sectionId: int, gradeCode: string, level: string}> */
    public array $studentPlacements = [];

    /** @var array<int, list<string>> accountId => gradeCodes */
    public array $coordinatedGradesByAccount = [];

    /** @var array<int, list<int>> accountId => sectionIds */
    public array $teacherSectionsByAccount = [];

    /** @var array<string, list<array{accountId: ?int, email: ?string, name: string}>> role => contacts */
    public array $staffByRole = [];

    /** @var array<int, array{accountId: ?int, email: ?string, name: string}> accountId => contact */
    public array $staffByAccountId = [];

    /** @var array<int, list<array{accountId: ?int, email: ?string, name: string, isLegal?: bool}>> studentId => contacts */
    public array $guardiansByStudent = [];

    /** @var array<string, list<array{accountId: ?int, email: ?string, name: string}>> gradeCode => contacts */
    public array $coordinatorsByGrade = [];

    /** @var array<string, list<array{accountId: ?int, email: ?string, name: string}>> key => contacts */
    public array $announcementRecipients = [];

    /** @var array<int, list<int>> accountId => studentIds */
    public array $representedStudentsByAccount = [];

    /** @var array<int, array{id: int, fullName: string, identification: string}> */
    public array $students = [];

    /** @var array<int, array{termPercentage: ?float, annualPercentage: ?float}> studentId => percentages */
    public array $riskyStudents = [];

    public function activeSchoolYearId(): ?int
    {
        return $this->activeYearId;
    }

    public function activeYearSections(): array
    {
        return $this->sections;
    }

    public function sectionInYear(int $schoolYearId, int $sectionId): ?array
    {
        foreach ($this->sections as $section) {
            if ($section['id'] === $sectionId) {
                return $section;
            }
        }

        return null;
    }

    public function activeStudentPlacement(int $studentId): ?array
    {
        return $this->studentPlacements[$studentId] ?? null;
    }

    public function coordinatedGrades(int $accountId): array
    {
        return $this->coordinatedGradesByAccount[$accountId] ?? [];
    }

    public function teacherSectionIds(int $accountId): array
    {
        return $this->teacherSectionsByAccount[$accountId] ?? [];
    }

    public function activeStaffByRoles(array $roles): array
    {
        $result = [];

        foreach ($roles as $role) {
            foreach ($this->staffByRole[$role] ?? [] as $contact) {
                $result[] = $contact;
            }
        }

        return $result;
    }

    public function staffByAccountIds(array $accountIds): array
    {
        $result = [];

        foreach ($accountIds as $id) {
            if (isset($this->staffByAccountId[$id])) {
                $result[$id] = $this->staffByAccountId[$id];
            }
        }

        return $result;
    }

    public function guardiansOfStudents(array $studentIds, bool $onlyLegal = false): array
    {
        $result = [];

        foreach ($studentIds as $studentId) {
            foreach ($this->guardiansByStudent[$studentId] ?? [] as $contact) {
                if ($onlyLegal && ! ($contact['isLegal'] ?? true)) {
                    continue;
                }

                $result[] = [
                    'accountId' => $contact['accountId'],
                    'email' => $contact['email'],
                    'name' => $contact['name'],
                ];
            }
        }

        return $result;
    }

    public function coordinatorsForGradeOrLeadership(int $schoolYearId, string $gradeCode): array
    {
        if (isset($this->coordinatorsByGrade[$gradeCode]) && $this->coordinatorsByGrade[$gradeCode] !== []) {
            return $this->coordinatorsByGrade[$gradeCode];
        }

        return $this->activeStaffByRoles(['Director', 'Administrador']);
    }

    public function recipientsForAnnouncement(AnnouncementAudience $audience): array
    {
        $key = implode(':', [
            $audience->type,
            $audience->level ?? '-',
            $audience->grade ?? '-',
            $audience->sectionId ?? '-',
            $audience->targetRoles,
        ]);

        return $this->announcementRecipients[$key] ?? ($this->announcementRecipients['*'] ?? []);
    }

    public function isGuardian(int $accountId): bool
    {
        return ($this->representedStudentsByAccount[$accountId] ?? []) !== [];
    }

    public function representedStudentIds(int $accountId): array
    {
        return $this->representedStudentsByAccount[$accountId] ?? [];
    }

    public function studentIdentities(array $studentIds): array
    {
        $result = [];

        foreach ($studentIds as $id) {
            if (isset($this->students[$id])) {
                $result[$id] = $this->students[$id];
            }
        }

        return $result;
    }

    public function studentsAtRisk(int $schoolYearId, int $term, array $studentIds): array
    {
        $result = [];

        foreach ($studentIds as $id) {
            if (isset($this->riskyStudents[$id])) {
                $result[$id] = $this->riskyStudents[$id];
            }
        }

        return $result;
    }
}
