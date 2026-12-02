<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\ShowStudentPortal;

use AulaX\GuardianPortal\Application\Port\AcademicProgressPort;
use AulaX\GuardianPortal\Application\Port\AttendancePortalPort;
use AulaX\GuardianPortal\Application\Port\EnrollmentHistoryPort;
use AulaX\GuardianPortal\Application\Port\GuardianIdentityPort;
use AulaX\GuardianPortal\Application\Port\StudentSummonsPort;
use AulaX\GuardianPortal\Application\Port\ValidDocumentsPort;
use AulaX\GuardianPortal\Domain\AcademicProgressPolicy;
use AulaX\GuardianPortal\Domain\AcademicYearSelector;
use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Composes the full read-only Guardian Portal view for one represented student
 * and selected school year across all 8 source modules without exposing health
 * data or third-party records (SPEC-020 POR-R01 – R05, R07; ADR 0009).
 */
final readonly class ShowStudentPortalQuery
{
    public function __construct(
        private GuardianIdentityPort $identity,
        private EnrollmentHistoryPort $enrollments,
        private AcademicProgressPort $progress,
        private AttendancePortalPort $attendance,
        private ValidDocumentsPort $documents,
        private StudentSummonsPort $summons,
        private AcademicYearSelector $yearSelector = new AcademicYearSelector,
        private AcademicProgressPolicy $progressPolicy = new AcademicProgressPolicy,
    ) {}

    /**
     * @throws AuthorizationDenied When $accountId does not represent $studentId.
     */
    public function __invoke(int $accountId, int $studentId, ?int $requestedYearId = null): StudentPortalView
    {
        // Strict ownership guard FIRST before querying any academic/document module (POR-R07.1, R07.2).
        $student = $this->identity->representedStudentProfile($accountId, $studentId);

        $rawYears = $this->enrollments->enrolledYearsOf($studentId);
        $yearsById = [];
        $selectorInput = [];

        foreach ($rawYears as $year) {
            $yearsById[$year['id']] = $year;
            $selectorInput[] = [
                'id' => $year['id'],
                'name' => $year['name'],
                'status' => $year['status'],
                'startsOn' => $year['startsOn'],
            ];
        }

        $selection = $this->yearSelector->select($selectorInput, $requestedYearId);
        $selectedYearId = $selection['selectedYearId'];
        $selectedYear = $selectedYearId !== null ? ($yearsById[$selectedYearId] ?? null) : null;

        $placement = null;
        $academics = null;
        $attendance = null;

        if ($selectedYearId !== null && $selectedYear !== null) {
            $placement = $this->enrollments->placementInYear($selectedYearId, $studentId);

            if ($placement !== null) {
                $rawProgress = $this->progress->progressForStudent($studentId, $selectedYearId, $placement['sectionId']);

                if ($rawProgress !== null) {
                    $yearStatus = $selectedYear['status'];
                    $termStatuses = $selectedYear['termStatuses'];

                    $academics = [
                        'level' => $rawProgress['level'],
                        'canShowFinal' => $this->progressPolicy->canShowFinalResult($yearStatus, $termStatuses),
                        'termStatuses' => $termStatuses,
                        'mediaSubjects' => $rawProgress['level'] === 'media_general'
                            ? $this->progressPolicy->applyToMediaSubjects($rawProgress['mediaSubjects'], $yearStatus, $termStatuses)
                            : [],
                        'pendings' => $rawProgress['pendings'],
                        'primary' => $rawProgress['level'] === 'primaria'
                            ? $this->progressPolicy->applyToPrimaryMarks($rawProgress['primaryMarks'], $yearStatus, $termStatuses)
                            : null,
                        'initial' => $rawProgress['level'] === 'inicial'
                            ? $this->progressPolicy->applyToInitialReports($rawProgress['initialReports'], $termStatuses)
                            : null,
                    ];
                }

                $attendance = $this->attendance->attendanceForStudent($studentId, $selectedYearId, $placement['level']);
            }
        }

        $documents = $this->documents->validDocumentsForStudent($studentId, $selectedYearId);
        $summons = $this->summons->summonsForStudent($studentId);

        return new StudentPortalView(
            student: $student,
            enrolledYears: $selection['years'],
            selectedYearId: $selectedYearId,
            selectedYearName: $selectedYear['name'] ?? null,
            selectedYearStatus: $selectedYear['status'] ?? null,
            placement: $placement,
            academics: $academics,
            attendance: $attendance,
            documents: $documents,
            summons: $summons,
        );
    }
}
