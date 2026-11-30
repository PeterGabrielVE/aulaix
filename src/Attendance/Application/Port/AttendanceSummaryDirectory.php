<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

use AulaX\Attendance\Domain\AttendanceSummary;

/**
 * Light CQRS read port for SQL-aggregated attendance summaries and student
 * chronological records (constitution A-08, SPEC-018, ADR 0016).
 */
interface AttendanceSummaryDirectory
{
    /**
     * Aggregated attendance summaries grouped by student and term (1..3) for a
     * school year, across any section the student attended in that year
     * (ASI-R02.6, R05.1, R06.3, R07).
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<int, AttendanceSummary>> studentId => [term => AttendanceSummary]
     */
    public function summariesByTermForStudents(int $schoolYearId, array $studentIds): array;

    /**
     * Aggregated attendance summaries grouped by student and subject_id for
     * Media General sessions of a school year (optionally filtered by term;
     * ASI-R05.4).
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<int, AttendanceSummary>> studentId => [subjectId => AttendanceSummary]
     */
    public function summariesBySubjectForStudents(int $schoolYearId, array $studentIds, ?int $term = null): array;

    /**
     * Chronological attendance entries for a student in a school year
     * (newest first), optionally filtered by term (ASI-R06.1, R06.2).
     *
     * @return list<array{
     *     recordId: int,
     *     sessionId: int,
     *     term: int,
     *     sectionId: int,
     *     subjectId: ?int,
     *     occurredOn: string,
     *     status: string,
     *     note: ?string,
     *     justifiedBy: ?int,
     *     justifiedAt: ?string
     * }>
     */
    public function recordsForStudent(int $schoolYearId, int $studentId, ?int $term = null): array;
}
