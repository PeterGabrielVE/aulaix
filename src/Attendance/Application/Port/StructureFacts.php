<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

/**
 * Read port over AcademicStructure\Application (A-06).
 *
 * @phpstan-type SectionFact array{id: int, schoolYearId: int, gradeCode: string, gradeName: string, level: string, letter: string}
 */
interface StructureFacts
{
    /**
     * @return list<SectionFact>
     */
    public function sectionsOf(int $schoolYearId): array;

    /**
     * @return ?SectionFact
     */
    public function section(int $schoolYearId, int $sectionId): ?array;

    /**
     * Curriculum subject IDs configured for a grade in a school year.
     *
     * @return list<int>
     */
    public function curriculumOf(int $schoolYearId, string $gradeCode): array;

    /**
     * @return list<string> Grade codes coordinated by the account in the active year.
     */
    public function coordinatedGrades(int $accountId): array;

    /**
     * Teacher's guided sections and taught (sectionId, subjectId) pairs in the active year.
     *
     * @return array{
     *     guidedSectionIds: list<int>,
     *     taughtAssignments: list<array{sectionId: int, subjectId: int}>
     * }
     */
    public function teacherAssignments(int $accountId): array;
}
