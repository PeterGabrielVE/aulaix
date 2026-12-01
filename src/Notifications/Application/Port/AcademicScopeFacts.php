<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Port;

/**
 * Academic context port for summons and announcements scoping (A-06).
 */
interface AcademicScopeFacts
{
    public function activeSchoolYearId(): ?int;

    /**
     * @return list<array{id: int, gradeCode: string, gradeName: string, level: string, letter: string}>
     */
    public function activeYearSections(): array;

    /**
     * @return ?array{id: int, gradeCode: string, gradeName: string, level: string, letter: string}
     */
    public function sectionInYear(int $schoolYearId, int $sectionId): ?array;

    /**
     * Current placement of a student in the active school year (for summons scope).
     *
     * @return ?array{schoolYearId: int, sectionId: int, gradeCode: string, level: string}
     */
    public function activeStudentPlacement(int $studentId): ?array;

    /**
     * @return list<string> Grade codes coordinated by $accountId in the active year.
     */
    public function coordinatedGrades(int $accountId): array;

    /**
     * @return list<int> Section IDs guided or taught by $accountId in the active year.
     */
    public function teacherSectionIds(int $accountId): array;
}
