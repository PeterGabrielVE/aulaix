<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use DateTimeImmutable;

/**
 * Persistence port for the AttendanceSession aggregate (ADR 0016).
 */
interface AttendanceSessionRepository
{
    public function findById(AttendanceSessionId $id): ?AttendanceSession;

    /**
     * Looks up a session by its natural key (section, optional subject, date),
     * acquiring a row lock when called inside a write transaction.
     */
    public function findByKey(
        int $sectionId,
        ?int $subjectId,
        DateTimeImmutable $occurredOn,
        bool $forUpdate = false,
    ): ?AttendanceSession;

    /**
     * Loads the owning session for an individual attendance record ID.
     *
     * @return array{session: AttendanceSession, studentId: int}|null
     */
    public function findByRecordId(AttendanceRecordId $recordId, bool $forUpdate = false): ?array;

    /**
     * Loads all sessions of a school year in which the student has a record
     * within the given inclusive date range (ordered chronologically).
     *
     * @return list<AttendanceSession>
     */
    public function findForStudentInRange(
        int $schoolYearId,
        int $studentId,
        DateRange $range,
        bool $forUpdate = false,
    ): array;

    /**
     * Persists a new or modified AttendanceSession together with its entries
     * and returns the reconstituted aggregate with assigned IDs.
     */
    public function save(AttendanceSession $session): AttendanceSession;
}
