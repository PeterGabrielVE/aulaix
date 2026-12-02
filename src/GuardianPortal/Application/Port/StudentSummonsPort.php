<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\Port;

/**
 * Read port over Notifications\Application\Summons (ADR 0009, A-06, POR-R05.1).
 */
interface StudentSummonsPort
{
    /**
     * @param  list<int>  $studentIds
     * @return array<int, int> studentId => pendingSummonsCount
     */
    public function pendingCountsForStudents(array $studentIds): array;

    /**
     * @return list<array{
     *     id: int,
     *     scheduledAt: string,
     *     location: string,
     *     reasonCategory: string,
     *     reasonLabel: string,
     *     detail: string,
     *     status: string,
     *     statusLabel: string,
     *     isFinal: bool,
     *     createdByName: string,
     *     rescheduleRequestNote: ?string,
     *     outcomeNotes: ?string,
     *     cancelReason: ?string
     * }>
     */
    public function summonsForStudent(int $studentId): array;
}
