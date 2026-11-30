<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\Port\StudentRecordFacts;

final class FakeStudentRecordFacts implements StudentRecordFacts
{
    /** @var array<int, array{id: int, givenNames: string, familyNames: string, fullName: string, identification: string, status: string, latestWithdrawalDate: ?string, latestWithdrawalReason: ?string}> */
    public array $students = [];

    /** @var array<int, list<array{enrollmentId: int, schoolYearId: int, sectionId: int, gradeCode: string, gradeName: string, level: string, sectionLetter: string, startsOn: string, endsOn: ?string, endReason: ?string, isCurrent: bool, outcome: ?string, outcomeLabel: ?string, waitsToGraduate: bool, graduated: bool}>> */
    public array $enrollments = [];

    /** @var array<string, list<array{studentId: int, givenNames: string, familyNames: string, fullName: string, identification: string, outcome: ?string, outcomeLabel: ?string, graduated: bool}>> */
    public array $sectionStudents = [];

    public function student(int $studentId): ?array
    {
        return $this->students[$studentId] ?? null;
    }

    public function enrollmentsOf(int $studentId): array
    {
        return $this->enrollments[$studentId] ?? [];
    }

    public function eligibleSectionStudents(int $schoolYearId, int $sectionId, ?string $termEndDate): array
    {
        return $this->sectionStudents["{$schoolYearId}:{$sectionId}"] ?? [];
    }
}
