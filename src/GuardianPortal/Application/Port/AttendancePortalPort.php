<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\Port;

/**
 * Read port over Attendance\Application\Summary (ADR 0009, A-06).
 */
interface AttendancePortalPort
{
    /**
     * @param  list<int>  $studentIds
     * @return array<int, bool> studentId => isAtRisk
     */
    public function riskFlagsForStudents(array $studentIds, int $schoolYearId): array;

    /**
     * @return array{
     *     terms: list<array{
     *         term: int,
     *         total: int,
     *         present: int,
     *         late: int,
     *         absent: int,
     *         justified: int,
     *         percentage: ?float,
     *         isAtRisk: bool
     *     }>,
     *     annual: array{
     *         total: int,
     *         present: int,
     *         late: int,
     *         absent: int,
     *         justified: int,
     *         percentage: ?float,
     *         isAtRisk: bool
     *     },
     *     bySubject: list<array{
     *         subjectId: int,
     *         subjectName: string,
     *         total: int,
     *         absent: int,
     *         justified: int,
     *         percentage: ?float,
     *         isAtRisk: bool
     *     }>,
     *     atRisk: bool,
     *     recentIncidents: list<array{
     *         occurredOn: string,
     *         term: int,
     *         status: string,
     *         statusLabel: string,
     *         subjectName: ?string,
     *         note: ?string
     *     }>
     * }
     */
    public function attendanceForStudent(int $studentId, int $schoolYearId, string $level): array;
}
