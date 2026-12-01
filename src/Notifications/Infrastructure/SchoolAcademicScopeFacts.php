<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure;

use AulaX\AcademicCalendar\Application\SchoolYearLookup;
use AulaX\AcademicCalendar\Application\SchoolYearNotFound;
use AulaX\AcademicStructure\Application\Grades\GradesQuery;
use AulaX\AcademicStructure\Application\Grades\GradeView;
use AulaX\AcademicStructure\Application\MyAssignments\MyAssignmentsQuery;
use AulaX\AcademicStructure\Application\Overview\CoordinatedGradesQuery;
use AulaX\AcademicStructure\Application\SectionsOfYear\SectionsOfYearQuery;
use AulaX\AcademicStructure\Application\TeachingQuery;
use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;
use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Shared\Domain\AuthorizationDenied;

final readonly class SchoolAcademicScopeFacts implements AcademicScopeFacts
{
    public function __construct(
        private SchoolYearLookup $years,
        private SectionsOfYearQuery $sections,
        private GradesQuery $grades,
        private CoordinatedGradesQuery $coordinated,
        private TeachingQuery $teaching,
        private MyAssignmentsQuery $myAssignments,
        private SectionEnrollmentsOnDateQuery $enrollments,
    ) {}

    public function activeSchoolYearId(): ?int
    {
        return $this->years->activeYear();
    }

    public function activeYearSections(): array
    {
        $yearId = $this->activeSchoolYearId();

        if ($yearId === null) {
            return [];
        }

        try {
            $summaries = ($this->sections)($yearId);
        } catch (SchoolYearNotFound) {
            return [];
        }

        $gradesByCode = array_column(
            array_map(fn (GradeView $grade) => [$grade->code, $grade], ($this->grades)()),
            1,
            0,
        );

        $result = [];

        foreach ($summaries as $section) {
            $grade = $gradesByCode[$section->grade] ?? null;

            if ($grade === null) {
                continue;
            }

            $result[] = [
                'id' => $section->id,
                'gradeCode' => $grade->code,
                'gradeName' => $grade->name,
                'level' => $grade->level,
                'letter' => $section->letter,
            ];
        }

        return $result;
    }

    public function sectionInYear(int $schoolYearId, int $sectionId): ?array
    {
        try {
            $summaries = ($this->sections)($schoolYearId);
        } catch (SchoolYearNotFound) {
            return null;
        }

        $gradesByCode = array_column(
            array_map(fn (GradeView $grade) => [$grade->code, $grade], ($this->grades)()),
            1,
            0,
        );

        foreach ($summaries as $section) {
            if ($section->id !== $sectionId) {
                continue;
            }

            $grade = $gradesByCode[$section->grade] ?? null;

            if ($grade === null) {
                return null;
            }

            return [
                'id' => $section->id,
                'gradeCode' => $grade->code,
                'gradeName' => $grade->name,
                'level' => $grade->level,
                'letter' => $section->letter,
            ];
        }

        return null;
    }

    public function activeStudentPlacement(int $studentId): ?array
    {
        $yearId = $this->activeSchoolYearId();

        if ($yearId === null) {
            return null;
        }

        foreach ($this->enrollments->studentPlacementsInYear($yearId, $studentId) as $placement) {
            if ($placement['isCurrent']) {
                return [
                    'schoolYearId' => $yearId,
                    'sectionId' => $placement['sectionId'],
                    'gradeCode' => $placement['gradeCode'],
                    'level' => $placement['level'],
                ];
            }
        }

        return null;
    }

    public function coordinatedGrades(int $accountId): array
    {
        try {
            return ($this->coordinated)($accountId);
        } catch (AuthorizationDenied) {
            return [];
        }
    }

    public function teacherSectionIds(int $accountId): array
    {
        $ids = $this->teaching->sectionsOf($accountId);

        if ($ids !== []) {
            return $ids;
        }

        $view = ($this->myAssignments)($accountId);
        $combined = [];

        foreach ($view->guiding as $item) {
            $combined[(int) $item['sectionId']] = (int) $item['sectionId'];
        }

        foreach ($view->teaching as $item) {
            $combined[(int) $item['sectionId']] = (int) $item['sectionId'];
        }

        return array_values($combined);
    }
}
