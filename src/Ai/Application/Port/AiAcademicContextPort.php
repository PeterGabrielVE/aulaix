<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Port;

/**
 * Read-only port supplying strictly non-medical student/section/subject facts
 * and anonymous aggregate metrics from upstream Application queries (A-06,
 * AIA-R01.3, R03.2, R04.1, R06.1).
 */
interface AiAcademicContextPort
{
    /**
     * @return ?array{id: int, name: string, openTerm: ?int}
     */
    public function activeSchoolYear(): ?array;

    /**
     * Sections of the active year visible in the AI workspace.
     *
     * @return list<array{
     *     id: int,
     *     gradeCode: string,
     *     gradeName: string,
     *     level: string,
     *     letter: string,
     *     label: string,
     *     subjects: list<array{id: int, name: string}>,
     *     students: list<array{id: int, fullName: string}>
     * }>
     */
    public function activeYearSections(int $schoolYearId): array;

    /**
     * @return ?array{id: int, schoolYearId: int, gradeCode: string, gradeName: string, level: string, letter: string, label: string}
     */
    public function findSection(int $schoolYearId, int $sectionId): ?array;

    /**
     * Basic student identity (NEVER health fields!) + guardian names for
     * pseudonymization, only if enrolled in $sectionId in $schoolYearId.
     *
     * @return ?array{
     *     studentId: int,
     *     givenNames: string,
     *     familyNames: string,
     *     identification: string,
     *     address: ?string,
     *     emergencyPhone: ?string,
     *     guardians: list<array{givenNames: string, familyNames: string, document: ?string, phone: ?string, email: ?string}>,
     *     attendancePercentage: ?float,
     *     unjustifiedAbsences: int
     * }
     */
    public function studentPedagogicalContext(int $schoolYearId, int $sectionId, int $studentId): ?array;

    public function subjectNameInCurriculum(int $schoolYearId, string $gradeCode, int $subjectId): ?string;

    /**
     * Strictly anonymous aggregate metrics for a section (ZERO student names
     * or IDs, AIA-R06.1).
     *
     * @return array{
     *     studentCount: int,
     *     evaluatedCount: int,
     *     level: string,
     *     averageScore: ?float,
     *     failingCount: int,
     *     literalDistribution: array<string, int>,
     *     subjectFailureRates: list<array{subjectName: string, evaluated: int, failed: int, failurePercent: float}>,
     *     attendanceSessions: int,
     *     attendanceAtRiskCount: int
     * }
     */
    public function anonymousSectionMetrics(int $schoolYearId, int $sectionId, ?int $term): array;
}
