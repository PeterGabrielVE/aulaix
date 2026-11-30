<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure;

use AulaX\AcademicCalendar\Application\SchoolYearNotFound;
use AulaX\AcademicStructure\Application\Grades\CurriculumQuery;
use AulaX\AcademicStructure\Application\Grades\GradesQuery;
use AulaX\AcademicStructure\Application\Grades\GradeView;
use AulaX\AcademicStructure\Application\MyAssignments\MyAssignmentsQuery;
use AulaX\AcademicStructure\Application\Overview\CoordinatedGradesQuery;
use AulaX\AcademicStructure\Application\SectionsOfYear\SectionsOfYearQuery;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Reads sections, grade levels, curriculum subjects, Coordinator grades and
 * Teacher assignments from AcademicStructure\Application (A-06).
 */
final readonly class StructureAttendanceFacts implements StructureFacts
{
    public function __construct(
        private SectionsOfYearQuery $sections,
        private GradesQuery $grades,
        private CurriculumQuery $curriculum,
        private CoordinatedGradesQuery $coordinated,
        private MyAssignmentsQuery $myAssignments,
    ) {}

    public function sectionsOf(int $schoolYearId): array
    {
        try {
            $summaries = ($this->sections)($schoolYearId);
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
                'schoolYearId' => $schoolYearId,
                'gradeCode' => $grade->code,
                'gradeName' => $grade->name,
                'level' => $grade->level,
                'letter' => $section->letter,
            ];
        }

        return $result;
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
        try {
            return ($this->curriculum)($schoolYearId, $gradeCode);
        } catch (SchoolYearNotFound|BusinessRuleViolation) {
            return [];
        }
    }

    public function coordinatedGrades(int $accountId): array
    {
        try {
            return ($this->coordinated)($accountId);
        } catch (AuthorizationDenied) {
            return [];
        }
    }

    public function teacherAssignments(int $accountId): array
    {
        $view = ($this->myAssignments)($accountId);

        $guided = array_values(array_map(
            fn (array $item) => (int) $item['sectionId'],
            $view->guiding,
        ));

        $taught = array_values(array_map(
            fn (array $item) => [
                'sectionId' => (int) $item['sectionId'],
                'subjectId' => (int) $item['subjectId'],
            ],
            $view->teaching,
        ));

        return [
            'guidedSectionIds' => $guided,
            'taughtAssignments' => $taught,
        ];
    }
}
