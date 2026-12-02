<?php

declare(strict_types=1);

namespace AulaX\Ai\Infrastructure;

use AulaX\AcademicCalendar\Application\CalendarContext\CalendarContextQuery;
use AulaX\AcademicCalendar\Application\SchoolYearLookup;
use AulaX\AcademicCalendar\Application\SchoolYearNotFound;
use AulaX\AcademicStructure\Application\Grades\CurriculumQuery;
use AulaX\AcademicStructure\Application\Grades\GradesQuery;
use AulaX\AcademicStructure\Application\Grades\GradeView;
use AulaX\AcademicStructure\Application\SectionsOfYear\SectionsOfYearQuery;
use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Attendance\Application\Summary\StudentAttendancePortalQuery;
use AulaX\Catalogs\Application\Subjects;
use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;
use AulaX\Evaluation\Application\Analytics\SectionEvaluationStatsQuery;
use AulaX\Students\Application\Ai\StudentAiBasicFactsQuery;

/**
 * Composes strictly non-medical student context and anonymous aggregate
 * section metrics from upstream Application queries (A-06, ADR 0018).
 */
final readonly class SchoolAiAcademicContextAdapter implements AiAcademicContextPort
{
    public function __construct(
        private SchoolYearLookup $yearLookup,
        private CalendarContextQuery $calendarContext,
        private SectionsOfYearQuery $sections,
        private GradesQuery $grades,
        private CurriculumQuery $curriculum,
        private Subjects $subjects,
        private SectionEnrollmentsOnDateQuery $enrollments,
        private StudentAiBasicFactsQuery $students,
        private SectionEvaluationStatsQuery $evaluationStats,
        private StudentAttendancePortalQuery $attendance,
    ) {}

    public function activeSchoolYear(): ?array
    {
        $yearId = $this->yearLookup->activeYear();

        if ($yearId === null) {
            return null;
        }

        $ctx = ($this->calendarContext)();

        return [
            'id' => $yearId,
            'name' => $ctx->activeYearName ?? '',
            'openTerm' => $ctx->openTerm,
        ];
    }

    public function activeYearSections(int $schoolYearId): array
    {
        try {
            $summaries = ($this->sections)($schoolYearId);
        } catch (SchoolYearNotFound) {
            return [];
        }

        $gradesByCode = $this->gradesByCode();
        $mediaSubjectNames = array_column($this->subjects->ofLevel('media_general'), 'name', 'id');
        $curriculaCache = [];
        $result = [];

        foreach ($summaries as $section) {
            $grade = $gradesByCode[$section->grade] ?? null;

            if ($grade === null) {
                continue;
            }

            $sectionSubjects = [];

            if ($grade->level === 'media_general') {
                $curriculaCache[$grade->code] ??= ($this->curriculum)($schoolYearId, $grade->code);

                foreach ($curriculaCache[$grade->code] as $subjectId) {
                    $sectionSubjects[] = [
                        'id' => $subjectId,
                        'name' => $mediaSubjectNames[$subjectId] ?? "Materia #{$subjectId}",
                    ];
                }
            }

            $sectionStudents = [];

            if (in_array($grade->level, ['inicial', 'primaria'], true)) {
                $ids = $this->enrollments->studentIdsInSection($schoolYearId, $section->id, includeEnded: false);
                $sectionStudents = $this->students->namesByIds($ids);
            }

            $result[] = [
                'id' => $section->id,
                'gradeCode' => $grade->code,
                'gradeName' => $grade->name,
                'level' => $grade->level,
                'letter' => $section->letter,
                'label' => "{$grade->name} «{$section->letter}»",
                'subjects' => $sectionSubjects,
                'students' => $sectionStudents,
            ];
        }

        return $result;
    }

    public function findSection(int $schoolYearId, int $sectionId): ?array
    {
        try {
            $summaries = ($this->sections)($schoolYearId);
        } catch (SchoolYearNotFound) {
            return null;
        }

        $gradesByCode = $this->gradesByCode();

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
                'schoolYearId' => $schoolYearId,
                'gradeCode' => $grade->code,
                'gradeName' => $grade->name,
                'level' => $grade->level,
                'letter' => $section->letter,
                'label' => "{$grade->name} «{$section->letter}»",
            ];
        }

        return null;
    }

    public function studentPedagogicalContext(int $schoolYearId, int $sectionId, int $studentId): ?array
    {
        $section = $this->findSection($schoolYearId, $sectionId);

        if ($section === null) {
            return null;
        }

        $enrolledIds = $this->enrollments->studentIdsInSection($schoolYearId, $sectionId, includeEnded: true);

        if (! in_array($studentId, $enrolledIds, true)) {
            return null;
        }

        $basic = $this->students->forStudent($studentId);

        if ($basic === null) {
            return null;
        }

        $attView = ($this->attendance)($studentId, $schoolYearId, $section['level']);

        return $basic + [
            'attendancePercentage' => $attView->annual->effectivePercentage,
            'unjustifiedAbsences' => $attView->annual->unjustifiedAbsences,
        ];
    }

    public function subjectNameInCurriculum(int $schoolYearId, string $gradeCode, int $subjectId): ?string
    {
        try {
            $curriculumIds = ($this->curriculum)($schoolYearId, $gradeCode);
        } catch (SchoolYearNotFound) {
            return null;
        }

        if (! in_array($subjectId, $curriculumIds, true)) {
            return null;
        }

        $names = array_column($this->subjects->ofLevel('media_general'), 'name', 'id');

        return $names[$subjectId] ?? null;
    }

    public function anonymousSectionMetrics(int $schoolYearId, int $sectionId, ?int $term): array
    {
        $section = $this->findSection($schoolYearId, $sectionId);

        if ($section === null) {
            return [
                'studentCount' => 0,
                'evaluatedCount' => 0,
                'level' => 'media_general',
                'averageScore' => null,
                'failingCount' => 0,
                'literalDistribution' => [],
                'subjectFailureRates' => [],
                'attendanceSessions' => 0,
                'attendanceAtRiskCount' => 0,
            ];
        }

        $studentIds = $this->enrollments->studentIdsInSection($schoolYearId, $sectionId, includeEnded: false);
        $eval = ($this->evaluationStats)($schoolYearId, $sectionId, $section['level'], $studentIds, $term);
        $att = $this->attendance->sectionRiskStats($schoolYearId, $studentIds, $section['level'], $term);

        return [
            'studentCount' => count($studentIds),
            'evaluatedCount' => $eval['evaluatedCount'],
            'level' => $section['level'],
            'averageScore' => $eval['averageScore'],
            'failingCount' => $eval['failingCount'],
            'literalDistribution' => $eval['literalDistribution'],
            'subjectFailureRates' => $eval['subjectFailureRates'],
            'attendanceSessions' => $att['sessions'],
            'attendanceAtRiskCount' => $att['atRiskCount'],
        ];
    }

    /**
     * @return array<string, GradeView>
     */
    private function gradesByCode(): array
    {
        $map = [];

        foreach (($this->grades)() as $grade) {
            $map[$grade->code] = $grade;
        }

        return $map;
    }
}
