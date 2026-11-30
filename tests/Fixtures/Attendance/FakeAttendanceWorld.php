<?php

declare(strict_types=1);

namespace Tests\Fixtures\Attendance;

use AulaX\Attendance\Application\Port\CalendarFacts;
use AulaX\Attendance\Application\Port\RosterFacts;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Application\Port\StudentFacts;
use AulaX\Attendance\Application\Port\SubjectFacts;

final class FakeAttendanceWorld implements CalendarFacts, RosterFacts, StructureFacts, StudentFacts, SubjectFacts
{
    /** @var list<array{id: int, name: string, status: string, startsOn: string, endsOn: string, terms: list<array{number: int, startsOn: string, endsOn: string, status: string}>}> */
    public array $years = [];

    /** @var array<int, list<array{id: int, schoolYearId: int, gradeCode: string, gradeName: string, level: string, letter: string}>> */
    public array $sectionsByYear = [];

    /** @var array<string, list<int>> */
    public array $curriculum = [];

    /** @var array<int, list<string>> */
    public array $coordinatedByAccount = [];

    /** @var array<int, array{guidedSectionIds: list<int>, taughtAssignments: list<array{sectionId: int, subjectId: int}>}> */
    public array $teacherAssignmentsByAccount = [];

    /** @var list<array{studentId: int, schoolYearId: int, sectionId: int, gradeCode: string, level: string, startsOn: string, endsOn: ?string, isCurrent: bool}> */
    public array $enrollments = [];

    /** @var array<int, array{id: int, fullName: string, identification: string}> */
    public array $students = [];

    /** @var array<int, string> */
    public array $subjects = [];

    public function activeSchoolYearId(): ?int
    {
        foreach ($this->years as $year) {
            if ($year['status'] === 'active') {
                return $year['id'];
            }
        }

        return null;
    }

    public function schoolYears(): array
    {
        return $this->years;
    }

    public function schoolYear(int $schoolYearId): ?array
    {
        foreach ($this->years as $year) {
            if ($year['id'] === $schoolYearId) {
                return $year;
            }
        }

        return null;
    }

    public function termForDate(int $schoolYearId, string $date): ?array
    {
        $year = $this->schoolYear($schoolYearId);

        if ($year === null) {
            return null;
        }

        foreach ($year['terms'] as $term) {
            if ($date >= $term['startsOn'] && $date <= $term['endsOn']) {
                return $term;
            }
        }

        return null;
    }

    public function sectionsOf(int $schoolYearId): array
    {
        return $this->sectionsByYear[$schoolYearId] ?? [];
    }

    public function section(int $schoolYearId, int $sectionId): ?array
    {
        foreach ($this->sectionsOf($schoolYearId) as $section) {
            if ($section['id'] === $sectionId) {
                return $section;
            }
        }

        return null;
    }

    public function curriculumOf(int $schoolYearId, string $gradeCode): array
    {
        return $this->curriculum["{$schoolYearId}:{$gradeCode}"] ?? [];
    }

    public function coordinatedGrades(int $accountId): array
    {
        return $this->coordinatedByAccount[$accountId] ?? [];
    }

    public function teacherAssignments(int $accountId): array
    {
        return $this->teacherAssignmentsByAccount[$accountId] ?? [
            'guidedSectionIds' => [],
            'taughtAssignments' => [],
        ];
    }

    public function eligibleStudentIdsOnDate(int $schoolYearId, int $sectionId, string $date): array
    {
        $ids = [];

        foreach ($this->enrollments as $e) {
            if ($e['schoolYearId'] !== $schoolYearId || $e['sectionId'] !== $sectionId) {
                continue;
            }

            if ($e['startsOn'] <= $date && ($e['endsOn'] === null || $e['endsOn'] >= $date)) {
                $ids[$e['studentId']] = $e['studentId'];
            }
        }

        return array_values($ids);
    }

    public function studentIdsInSection(int $schoolYearId, int $sectionId, bool $includeEnded = false): array
    {
        $ids = [];

        foreach ($this->enrollments as $e) {
            if ($e['schoolYearId'] !== $schoolYearId || $e['sectionId'] !== $sectionId) {
                continue;
            }

            if ($includeEnded || $e['isCurrent']) {
                $ids[$e['studentId']] = $e['studentId'];
            }
        }

        return array_values($ids);
    }

    public function studentPlacementsInYear(int $schoolYearId, int $studentId): array
    {
        $rows = [];

        foreach ($this->enrollments as $e) {
            if ($e['schoolYearId'] === $schoolYearId && $e['studentId'] === $studentId) {
                $rows[] = [
                    'sectionId' => $e['sectionId'],
                    'gradeCode' => $e['gradeCode'],
                    'level' => $e['level'],
                    'startsOn' => $e['startsOn'],
                    'endsOn' => $e['endsOn'],
                    'isCurrent' => $e['isCurrent'],
                ];
            }
        }

        return $rows;
    }

    public function enrolledYearIdsOf(int $studentId): array
    {
        $years = [];

        foreach ($this->enrollments as $e) {
            if ($e['studentId'] === $studentId) {
                $years[$e['schoolYearId']] = $e['schoolYearId'];
            }
        }

        return array_reverse(array_values($years));
    }

    public function byIds(array $studentIds): array
    {
        $result = [];

        foreach ($studentIds as $id) {
            if (isset($this->students[$id])) {
                $result[$id] = $this->students[$id];
            }
        }

        return $result;
    }

    public function find(int $studentId): ?array
    {
        return $this->students[$studentId] ?? null;
    }

    public function namesByIds(array $subjectIds): array
    {
        $result = [];

        foreach ($subjectIds as $id) {
            if (isset($this->subjects[$id])) {
                $result[$id] = $this->subjects[$id];
            }
        }

        return $result;
    }

    public function ofLevel(string $level): array
    {
        $rows = [];

        foreach ($this->subjects as $id => $name) {
            $rows[] = ['id' => $id, 'name' => $name];
        }

        return $rows;
    }
}
