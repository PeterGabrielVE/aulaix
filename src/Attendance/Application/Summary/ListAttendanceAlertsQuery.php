<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

use AulaX\Attendance\Application\AttendanceAccess;
use AulaX\Attendance\Application\Port\AttendancePermissions;
use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Application\Port\CalendarFacts;
use AulaX\Attendance\Application\Port\RosterFacts;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Application\Port\StudentFacts;
use AulaX\Attendance\Application\Port\SubjectFacts;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSummary;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\Clock;

/**
 * Builds the Attendance dashboard & risk-alerts board, scoped by role/grade,
 * filterable by year/term/grade/section, ordered ascending by effective
 * attendance percentage (SPEC-018 ASI-R05.1 – R05.6, R08.2 – R08.5, ASI-NF02, NF03).
 */
final readonly class ListAttendanceAlertsQuery
{
    private AttendanceAccess $access;

    public function __construct(
        private AttendanceSummaryDirectory $directory,
        private CalendarFacts $calendar,
        private StructureFacts $structure,
        private RosterFacts $roster,
        private StudentFacts $students,
        private SubjectFacts $subjects,
        AttendancePermissions $permissions,
        private Clock $clock,
    ) {
        $this->access = new AttendanceAccess($permissions, $structure);
    }

    /**
     * @throws AuthorizationDenied
     */
    public function __invoke(
        ?int $schoolYearId = null,
        ?int $term = null,
        ?string $gradeCode = null,
        ?int $sectionId = null,
        bool $onlyAtRisk = false,
    ): AttendanceAlertsBoardView {
        $actor = $this->access->resolveActor();
        $years = $this->calendar->schoolYears();
        $selectedYearId = $schoolYearId ?? $this->calendar->activeSchoolYearId() ?? ($years[0]['id'] ?? null);
        $selectedYear = null;

        foreach ($years as $year) {
            if ($year['id'] === $selectedYearId) {
                $selectedYear = $year;
                break;
            }
        }

        $today = $this->clock->now()->format('Y-m-d');

        if ($selectedYear === null) {
            return new AttendanceAlertsBoardView(
                schoolYearId: null,
                schoolYearName: null,
                schoolYearStatus: null,
                selectedTerm: $term,
                selectedGrade: $gradeCode,
                selectedSectionId: $sectionId,
                onlyAtRisk: $onlyAtRisk,
                canManage: $actor->canManage,
                today: $today,
                schoolYears: $years,
                accessibleSections: [],
                totalStudents: 0,
                atRiskCount: 0,
                rows: [],
            );
        }

        $allSections = $this->structure->sectionsOf($selectedYear['id']);
        $policy = $this->access->policy();

        $accessible = [];
        $curriculumByGrade = [];
        $allSubjectIds = [];

        foreach ($allSections as $section) {
            $mode = AttendanceMode::forLevel($section['level']);

            if (! $policy->canViewSection($actor, $section['id'], $section['gradeCode'], $mode)) {
                continue;
            }

            if ($mode === AttendanceMode::BySubject) {
                $curriculumByGrade[$section['gradeCode']] ??= $this->structure->curriculumOf($selectedYear['id'], $section['gradeCode']);
                foreach ($curriculumByGrade[$section['gradeCode']] as $sid) {
                    $allSubjectIds[$sid] = $sid;
                }
            }

            $accessible[] = $section;
        }

        $subjectNames = $this->subjects->namesByIds(array_values($allSubjectIds));
        $accessibleSectionViews = [];

        foreach ($accessible as $section) {
            $mode = AttendanceMode::forLevel($section['level']);
            $sectionSubjects = [];

            if ($mode === AttendanceMode::BySubject) {
                foreach ($curriculumByGrade[$section['gradeCode']] ?? [] as $sid) {
                    if ($policy->canViewSheet($actor, $section['id'], $section['gradeCode'], $mode, $sid)) {
                        $sectionSubjects[] = [
                            'id' => $sid,
                            'name' => $subjectNames[$sid] ?? "Materia #{$sid}",
                            'canRecord' => $policy->canRecordIn($actor, $section['id'], $section['gradeCode'], $mode, $sid),
                        ];
                    }
                }
            }

            $accessibleSectionViews[] = [
                'id' => $section['id'],
                'gradeCode' => $section['gradeCode'],
                'gradeName' => $section['gradeName'],
                'level' => $section['level'],
                'letter' => $section['letter'],
                'mode' => $mode->value,
                'canRecordDaily' => $mode === AttendanceMode::Daily
                    && $policy->canRecordIn($actor, $section['id'], $section['gradeCode'], $mode, null),
                'subjects' => $sectionSubjects,
            ];
        }

        // Enforce explicit authorization when caller filters a section outside their scope.
        if ($sectionId !== null) {
            $matches = array_values(array_filter($accessible, fn (array $s) => $s['id'] === $sectionId));

            if ($matches === []) {
                $exists = $this->structure->section($selectedYear['id'], $sectionId);

                if ($exists !== null) {
                    throw new AuthorizationDenied('No tienes permiso para consultar la asistencia de esa sección.');
                }
            }
        }

        $filteredSections = array_values(array_filter($accessible, function (array $section) use ($gradeCode, $sectionId): bool {
            if ($gradeCode !== null && $gradeCode !== '' && $section['gradeCode'] !== $gradeCode) {
                return false;
            }

            if ($sectionId !== null && $section['id'] !== $sectionId) {
                return false;
            }

            return true;
        }));

        $includeEnded = $selectedYear['status'] === 'closed';
        $studentSectionMap = [];
        $mediaStudentIds = [];

        foreach ($filteredSections as $section) {
            foreach ($this->roster->studentIdsInSection($selectedYear['id'], $section['id'], $includeEnded) as $studentId) {
                $studentSectionMap[$studentId] = $section;

                if ($section['level'] === 'media_general') {
                    $mediaStudentIds[$studentId] = $studentId;
                }
            }
        }

        $studentIds = array_keys($studentSectionMap);

        if ($studentIds === []) {
            return new AttendanceAlertsBoardView(
                schoolYearId: $selectedYear['id'],
                schoolYearName: $selectedYear['name'],
                schoolYearStatus: $selectedYear['status'],
                selectedTerm: $term,
                selectedGrade: $gradeCode,
                selectedSectionId: $sectionId,
                onlyAtRisk: $onlyAtRisk,
                canManage: $actor->canManage,
                today: $today,
                schoolYears: $years,
                accessibleSections: $accessibleSectionViews,
                totalStudents: 0,
                atRiskCount: 0,
                rows: [],
            );
        }

        $studentInfo = $this->students->byIds($studentIds);
        $byTerm = $this->directory->summariesByTermForStudents($selectedYear['id'], $studentIds);
        $bySubject = $mediaStudentIds !== []
            ? $this->directory->summariesBySubjectForStudents($selectedYear['id'], array_values($mediaStudentIds), $term)
            : [];

        // Resolve any extra subject names found in historical sessions.
        $extraSubjectIds = [];
        foreach ($bySubject as $subjectMap) {
            foreach (array_keys($subjectMap) as $sid) {
                if (! isset($subjectNames[$sid])) {
                    $extraSubjectIds[$sid] = $sid;
                }
            }
        }
        if ($extraSubjectIds !== []) {
            $subjectNames += $this->subjects->namesByIds(array_values($extraSubjectIds));
        }

        $rows = [];
        $atRiskCount = 0;

        foreach ($studentInfo as $studentId => $info) {
            $section = $studentSectionMap[$studentId] ?? null;

            if ($section === null) {
                continue;
            }

            $summary = AttendanceSummary::empty();

            if ($term !== null) {
                $summary = $byTerm[$studentId][$term] ?? AttendanceSummary::empty();
            } else {
                foreach ($byTerm[$studentId] ?? [] as $termSummary) {
                    $summary = $summary->add($termSummary);
                }
            }

            $atRiskSubjects = [];

            foreach ($bySubject[$studentId] ?? [] as $sid => $subjectSummary) {
                if ($subjectSummary->isAtRisk()) {
                    $atRiskSubjects[] = SubjectAttendanceSummaryView::fromDomain(
                        $sid,
                        $subjectNames[$sid] ?? "Materia #{$sid}",
                        $subjectSummary,
                    );
                }
            }

            $isAtRisk = $summary->isAtRisk() || $atRiskSubjects !== [];

            if ($isAtRisk) {
                $atRiskCount++;
            }

            if ($onlyAtRisk && ! $isAtRisk) {
                continue;
            }

            $rows[] = new StudentRiskRowView(
                studentId: $studentId,
                fullName: $info['fullName'],
                identification: $info['identification'],
                sectionId: $section['id'],
                gradeCode: $section['gradeCode'],
                gradeName: $section['gradeName'],
                level: $section['level'],
                sectionLetter: $section['letter'],
                totalSessions: $summary->totalSessions,
                present: $summary->present,
                late: $summary->late,
                unjustifiedAbsences: $summary->unjustifiedAbsences,
                justifiedAbsences: $summary->justifiedAbsences,
                effectivePercentage: $summary->effectivePercentage(),
                atRisk: $isAtRisk,
                atRiskSubjects: $atRiskSubjects,
            );
        }

        // Order ascending by effective percentage (lowest/highest-risk first; students with no records last).
        usort($rows, static function (StudentRiskRowView $a, StudentRiskRowView $b): int {
            if ($a->effectivePercentage === null && $b->effectivePercentage === null) {
                return strcmp($a->fullName, $b->fullName);
            }

            if ($a->effectivePercentage === null) {
                return 1;
            }

            if ($b->effectivePercentage === null) {
                return -1;
            }

            $cmp = $a->effectivePercentage <=> $b->effectivePercentage;

            return $cmp !== 0 ? $cmp : strcmp($a->fullName, $b->fullName);
        });

        return new AttendanceAlertsBoardView(
            schoolYearId: $selectedYear['id'],
            schoolYearName: $selectedYear['name'],
            schoolYearStatus: $selectedYear['status'],
            selectedTerm: $term,
            selectedGrade: $gradeCode,
            selectedSectionId: $sectionId,
            onlyAtRisk: $onlyAtRisk,
            canManage: $actor->canManage,
            today: $today,
            schoolYears: $years,
            accessibleSections: $accessibleSectionViews,
            totalStudents: count($studentInfo),
            atRiskCount: $atRiskCount,
            rows: $rows,
        );
    }
}
