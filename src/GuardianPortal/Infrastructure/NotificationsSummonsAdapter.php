<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Infrastructure;

use AulaX\GuardianPortal\Application\Port\StudentSummonsPort;
use AulaX\Notifications\Application\Summons\StudentSummonsQuery;

/**
 * Bridges GuardianPortal to Notifications\Application\Summons (ADR 0009, A-06).
 */
final readonly class NotificationsSummonsAdapter implements StudentSummonsPort
{
    public function __construct(private StudentSummonsQuery $summons) {}

    public function pendingCountsForStudents(array $studentIds): array
    {
        return $this->summons->pendingCountsForStudents($studentIds);
    }

    public function summonsForStudent(int $studentId): array
    {
        return $this->summons->forStudent($studentId);
    }
}
