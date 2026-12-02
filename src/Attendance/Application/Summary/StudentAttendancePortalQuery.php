<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Application\Port\SubjectFacts;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Attendance\Domain\AttendanceSummary;

/**
 * Public Application read query for SPEC-020 GuardianPortal (A-06, POR-R03.1 –
 * R03.4, POR-NF02): returns term, annual and Media General per-subject
 * attendance summaries, risk flag (< 75 %) and recent non-present records for
 * a single student in a school year. Caller enforces guardian link.
 */
final readonly class StudentAttendancePortalQuery
{
    private const int MAX_RECENT_INCIDENTS = 30;

    public function __construct(
        private AttendanceSummaryDirectory $directory,
        private SubjectFacts $subjects,
    ) {}

    public function __invoke(int $studentId, int $schoolYearId, string $level): StudentAttendancePortalView
    {
        $byTerm = $this->directory->summariesByTermForStudents($schoolYearId, [$studentId])[$studentId] ?? [];
        $terms = [];
        $annual = AttendanceSummary::empty();
        $atRisk = false;

        for ($term = 1; $term <= 3; $term++) {
            $summary = $byTerm[$term] ?? AttendanceSummary::empty();

            if ($summary->hasRecords()) {
                $termView = TermAttendanceSummaryView::fromDomain($term, $summary);
                $terms[$term] = $termView;
                $annual = $annual->add($summary);

                if ($termView->atRisk) {
                    $atRisk = true;
                }
            }
        }

        $annualView = TermAttendanceSummaryView::fromDomain(null, $annual);

        if ($annualView->atRisk) {
            $atRisk = true;
        }

        $bySubject = [];
        $names = [];

        if ($level === 'media_general') {
            $rawSubjects = $this->directory->summariesBySubjectForStudents($schoolYearId, [$studentId])[$studentId] ?? [];
            $subjectIds = array_keys($rawSubjects);
            $names = $subjectIds !== [] ? $this->subjects->namesByIds($subjectIds) : [];

            foreach ($rawSubjects as $subjectId => $summary) {
                $view = SubjectAttendanceSummaryView::fromDomain(
                    $subjectId,
                    $names[$subjectId] ?? "Materia #{$subjectId}",
                    $summary,
                );
                $bySubject[] = $view;

                if ($view->atRisk) {
                    $atRisk = true;
                }
            }
        }

        $rawRecords = $this->directory->recordsForStudent($schoolYearId, $studentId);
        $incidentRecords = array_values(array_filter(
            $rawRecords,
            fn (array $row) => $row['status'] !== AttendanceStatus::Present->value,
        ));
        $incidentRecords = array_slice($incidentRecords, 0, self::MAX_RECENT_INCIDENTS);

        $missingIncidentSubjectIds = array_values(array_unique(array_filter(
            array_map(fn (array $row) => $row['subjectId'], $incidentRecords),
            fn (?int $id) => $id !== null && ! isset($names[$id]),
        )));
        $incidentSubjectNames = $names + ($missingIncidentSubjectIds !== [] ? $this->subjects->namesByIds($missingIncidentSubjectIds) : []);

        $recentIncidents = array_map(function (array $row) use ($incidentSubjectNames): array {
            $status = AttendanceStatus::from($row['status']);

            return [
                'occurredOn' => $row['occurredOn'],
                'term' => $row['term'],
                'status' => $status->value,
                'statusLabel' => $status->label(),
                'subjectName' => $row['subjectId'] !== null ? ($incidentSubjectNames[$row['subjectId']] ?? null) : null,
                'note' => $row['note'],
            ];
        }, $incidentRecords);

        return new StudentAttendancePortalView(
            studentId: $studentId,
            schoolYearId: $schoolYearId,
            terms: $terms,
            annual: $annualView,
            bySubject: $bySubject,
            atRisk: $atRisk,
            recentIncidents: $recentIncidents,
        );
    }

    /**
     * Batch risk flags across many students in a single SQL query for the
     * represented list and Guardian Home (POR-R01.1, R06.1, POR-NF02).
     *
     * @param  list<int>  $studentIds
     * @return array<int, bool> studentId => isAtRisk
     */
    public function riskFlagsForStudents(array $studentIds, int $schoolYearId): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $byTerm = $this->directory->summariesByTermForStudents($schoolYearId, $ids);
        $bySubject = $this->directory->summariesBySubjectForStudents($schoolYearId, $ids);
        $flags = [];

        foreach ($ids as $studentId) {
            $risk = false;
            $annual = AttendanceSummary::empty();

            foreach ($byTerm[$studentId] ?? [] as $summary) {
                if ($summary->isAtRisk()) {
                    $risk = true;
                }
                $annual = $annual->add($summary);
            }

            if ($annual->isAtRisk()) {
                $risk = true;
            }

            foreach ($bySubject[$studentId] ?? [] as $summary) {
                if ($summary->isAtRisk()) {
                    $risk = true;
                }
            }

            $flags[$studentId] = $risk;
        }

        return $flags;
    }

    /**
     * Anonymous aggregate attendance risk counts for a section (SPEC-021 F2-14,
     * AIA-R06.1). Never returns student names or IDs.
     *
     * @param  list<int>  $studentIds
     * @return array{sessions: int, atRiskCount: int}
     */
    public function sectionRiskStats(int $schoolYearId, array $studentIds, string $level, ?int $term = null): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return ['sessions' => 0, 'atRiskCount' => 0];
        }

        $byTerm = $this->directory->summariesByTermForStudents($schoolYearId, $ids);
        $bySubject = $level === 'media_general'
            ? $this->directory->summariesBySubjectForStudents($schoolYearId, $ids, $term)
            : [];

        $maxSessions = 0;
        $atRiskCount = 0;

        foreach ($ids as $studentId) {
            $isRisk = false;

            if ($term !== null) {
                $summary = $byTerm[$studentId][$term] ?? AttendanceSummary::empty();
                $maxSessions = max($maxSessions, $summary->totalSessions);

                if ($summary->isAtRisk()) {
                    $isRisk = true;
                }
            } else {
                $annual = AttendanceSummary::empty();

                foreach ($byTerm[$studentId] ?? [] as $summary) {
                    if ($summary->isAtRisk()) {
                        $isRisk = true;
                    }
                    $annual = $annual->add($summary);
                }
                $maxSessions = max($maxSessions, $annual->totalSessions);

                if ($annual->isAtRisk()) {
                    $isRisk = true;
                }
            }

            foreach ($bySubject[$studentId] ?? [] as $subjectSummary) {
                if ($subjectSummary->isAtRisk()) {
                    $isRisk = true;
                }
            }

            if ($isRisk) {
                $atRiskCount++;
            }
        }

        return ['sessions' => $maxSessions, 'atRiskCount' => $atRiskCount];
    }
}
