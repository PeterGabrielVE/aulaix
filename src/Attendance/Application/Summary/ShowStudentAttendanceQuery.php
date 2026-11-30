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
use AulaX\Attendance\Domain\AttendanceNotFound;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Attendance\Domain\AttendanceSummary;
use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Builds the student's attendance history and summaries for active or closed
 * school years (SPEC-018 ASI-R02.6, R05.1 – R05.4, R06.1, R06.2, ASI-NF03).
 */
final readonly class ShowStudentAttendanceQuery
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
    ) {
        $this->access = new AttendanceAccess($permissions, $structure);
    }

    /**
     * @throws AttendanceNotFound
     * @throws AuthorizationDenied
     */
    public function __invoke(int $studentId, ?int $schoolYearId = null, ?int $term = null): StudentAttendanceHistoryView
    {
        $actor = $this->access->resolveActor();
        $student = $this->students->find($studentId)
            ?? throw AttendanceNotFound::student();

        $allYears = $this->calendar->schoolYears();
        $enrolledYearIds = $this->roster->enrolledYearIdsOf($studentId);
        $availableYears = [];

        foreach ($allYears as $year) {
            if (in_array($year['id'], $enrolledYearIds, true) || $year['id'] === $schoolYearId) {
                $availableYears[] = [
                    'id' => $year['id'],
                    'name' => $year['name'],
                    'status' => $year['status'],
                ];
            }
        }

        $selectedYearId = $schoolYearId
            ?? (in_array($this->calendar->activeSchoolYearId(), $enrolledYearIds, true)
                ? $this->calendar->activeSchoolYearId()
                : ($enrolledYearIds[0] ?? $this->calendar->activeSchoolYearId()));

        $selectedYear = null;

        foreach ($allYears as $year) {
            if ($year['id'] === $selectedYearId) {
                $selectedYear = $year;
                break;
            }
        }

        if ($selectedYear === null) {
            return new StudentAttendanceHistoryView(
                studentId: $student['id'],
                studentFullName: $student['fullName'],
                studentIdentification: $student['identification'],
                schoolYearId: null,
                schoolYearName: null,
                schoolYearStatus: null,
                selectedTerm: $term,
                canJustify: false,
                availableYears: $availableYears,
                terms: [],
                annual: TermAttendanceSummaryView::fromDomain(null, AttendanceSummary::empty()),
                subjects: [],
                records: [],
            );
        }

        $placements = $this->roster->studentPlacementsInYear($selectedYear['id'], $studentId);
        $policy = $this->access->policy();

        if (! $actor->isInstitutionWide) {
            $canView = false;

            foreach ($placements as $placement) {
                $mode = AttendanceMode::forLevel($placement['level']);

                if ($policy->canViewSection($actor, $placement['sectionId'], $placement['gradeCode'], $mode)) {
                    $canView = true;
                    break;
                }
            }

            if (! $canView) {
                throw new AuthorizationDenied('No tienes permiso para consultar la asistencia de este estudiante.');
            }
        }

        $canJustifyStudent = false;

        if ($selectedYear['status'] === 'active' && $actor->canManage) {
            foreach ($placements as $placement) {
                if ($policy->canManageInGrade($actor, $placement['gradeCode'])) {
                    $canJustifyStudent = true;
                    break;
                }
            }
        }

        $sectionsById = [];

        foreach ($this->structure->sectionsOf($selectedYear['id']) as $section) {
            $sectionsById[$section['id']] = $section;
        }

        $byTerm = $this->directory->summariesByTermForStudents($selectedYear['id'], [$studentId])[$studentId] ?? [];
        $termViews = [];
        $annual = AttendanceSummary::empty();

        for ($t = 1; $t <= 3; $t++) {
            $summary = $byTerm[$t] ?? AttendanceSummary::empty();

            if ($summary->hasRecords()) {
                $termViews[$t] = TermAttendanceSummaryView::fromDomain($t, $summary);
                $annual = $annual->add($summary);
            }
        }

        $bySubject = $this->directory->summariesBySubjectForStudents($selectedYear['id'], [$studentId], $term)[$studentId] ?? [];
        $rawRecords = $this->directory->recordsForStudent($selectedYear['id'], $studentId, $term);

        $subjectIds = array_keys($bySubject);

        foreach ($rawRecords as $record) {
            if ($record['subjectId'] !== null) {
                $subjectIds[] = $record['subjectId'];
            }
        }

        $subjectNames = $this->subjects->namesByIds(array_values(array_unique($subjectIds)));

        $subjectViews = [];

        foreach ($bySubject as $sid => $subjectSummary) {
            $subjectViews[] = SubjectAttendanceSummaryView::fromDomain(
                $sid,
                $subjectNames[$sid] ?? "Materia #{$sid}",
                $subjectSummary,
            );
        }

        usort($subjectViews, static fn (SubjectAttendanceSummaryView $a, SubjectAttendanceSummaryView $b) => strcmp($a->subjectName, $b->subjectName));

        $recordViews = [];

        foreach ($rawRecords as $record) {
            $section = $sectionsById[$record['sectionId']] ?? null;
            $sectionLabel = $section !== null
                ? "{$section['gradeName']} «{$section['letter']}»"
                : "Sección #{$record['sectionId']}";
            $status = AttendanceStatus::from($record['status']);
            $canJustifyRow = $selectedYear['status'] === 'active'
                && $status === AttendanceStatus::Absent
                && $section !== null
                && $policy->canManageInGrade($actor, $section['gradeCode']);

            $recordViews[] = new AttendanceRecordDetailView(
                recordId: $record['recordId'],
                sessionId: $record['sessionId'],
                term: $record['term'],
                occurredOn: $record['occurredOn'],
                subjectId: $record['subjectId'],
                subjectName: $record['subjectId'] !== null ? ($subjectNames[$record['subjectId']] ?? "Materia #{$record['subjectId']}") : null,
                sectionLabel: $sectionLabel,
                status: $status->value,
                statusLabel: $status->label(),
                note: $record['note'],
                justifiedAt: $record['justifiedAt'],
                canJustify: $canJustifyRow,
            );
        }

        return new StudentAttendanceHistoryView(
            studentId: $student['id'],
            studentFullName: $student['fullName'],
            studentIdentification: $student['identification'],
            schoolYearId: $selectedYear['id'],
            schoolYearName: $selectedYear['name'],
            schoolYearStatus: $selectedYear['status'],
            selectedTerm: $term,
            canJustify: $canJustifyStudent,
            availableYears: $availableYears,
            terms: $termViews,
            annual: TermAttendanceSummaryView::fromDomain(null, $annual),
            subjects: $subjectViews,
            records: $recordViews,
        );
    }
}
