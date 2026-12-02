<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\ListRepresentedStudents;

use AulaX\GuardianPortal\Application\Port\AttendancePortalPort;
use AulaX\GuardianPortal\Application\Port\EnrollmentHistoryPort;
use AulaX\GuardianPortal\Application\Port\GuardianIdentityPort;
use AulaX\GuardianPortal\Application\Port\StudentSummonsPort;
use AulaX\GuardianPortal\Application\Port\ValidDocumentsPort;

/**
 * Lists every represented student of $accountId in the open institution with
 * active placement, attendance risk badge (< 75 %), pending summons count and
 * valid document count, in bounded bulk queries (SPEC-020 POR-R01.1, R01.4,
 * R01.5, R06.1, R06.2, POR-NF02).
 */
final readonly class ListRepresentedStudentsQuery
{
    public function __construct(
        private GuardianIdentityPort $identity,
        private EnrollmentHistoryPort $enrollments,
        private AttendancePortalPort $attendance,
        private ValidDocumentsPort $documents,
        private StudentSummonsPort $summons,
    ) {}

    public function __invoke(int $accountId): GuardianPortalIndexView
    {
        $rawStudents = $this->identity->representedStudents($accountId);
        $corrections = $this->identity->correctionsOf($accountId);

        $studentIds = array_map(fn (array $s) => $s['id'], $rawStudents);
        $activeYearId = $this->enrollments->activeSchoolYearId();

        $placements = $activeYearId !== null && $studentIds !== []
            ? $this->enrollments->currentPlacementsForStudents($activeYearId, $studentIds)
            : [];
        $riskFlags = $activeYearId !== null && $studentIds !== []
            ? $this->attendance->riskFlagsForStudents($studentIds, $activeYearId)
            : [];
        $summonsCounts = $studentIds !== []
            ? $this->summons->pendingCountsForStudents($studentIds)
            : [];
        $docCounts = $studentIds !== []
            ? $this->documents->validCountsForStudents($studentIds, $activeYearId)
            : [];

        $cards = [];
        $pendingSummonsTotal = 0;

        foreach ($rawStudents as $student) {
            $id = $student['id'];
            $placement = $placements[$id] ?? null;
            $pendingSummons = $summonsCounts[$id] ?? 0;
            $pendingSummonsTotal += $pendingSummons;

            $cards[] = new RepresentedStudentCardView(
                id: $id,
                fullName: $student['fullName'],
                identification: $student['identification'],
                status: $student['status'],
                sectionLabel: $placement['sectionLabel'] ?? null,
                level: $placement['level'] ?? null,
                attendanceAtRisk: $riskFlags[$id] ?? false,
                pendingSummonsCount: $pendingSummons,
                validDocumentsCount: $docCounts[$id] ?? 0,
            );
        }

        $pendingCorrectionsTotal = count(array_filter(
            $corrections,
            fn (array $c) => $c['status'] === 'pending',
        ));

        return new GuardianPortalIndexView(
            students: $cards,
            corrections: $corrections,
            pendingSummonsTotal: $pendingSummonsTotal,
            pendingCorrectionsTotal: $pendingCorrectionsTotal,
        );
    }
}
