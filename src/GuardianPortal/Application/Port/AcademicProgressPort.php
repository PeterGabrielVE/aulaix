<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\Port;

/**
 * Read port over Evaluation\Application\Progress (ADR 0009, A-06).
 */
interface AcademicProgressPort
{
    /**
     * @return ?array{
     *     level: string,
     *     mediaSubjects: list<array{
     *         subjectId: int,
     *         subjectName: string,
     *         terms: array<int, array{
     *             term: int,
     *             average: ?string,
     *             activities: list<array{name: string, date: ?string, weight: float, display: string}>
     *         }>,
     *         finalScore: ?string,
     *         revision: ?string,
     *         finalAfterRevision: ?string,
     *         failed: bool
     *     }>,
     *     pendings: list<array{
     *         subjectName: string,
     *         originGrade: string,
     *         originSchoolYear: string,
     *         standing: string,
     *         score: ?string,
     *         decidedIn: ?string
     *     }>,
     *     primaryMarks: array<string, array{literal: ?string, description: ?string, incomplete: bool}>,
     *     initialReports: array<string, array{description: ?string, incomplete: bool}>
     * }
     */
    public function progressForStudent(int $studentId, int $schoolYearId, int $sectionId): ?array;
}
