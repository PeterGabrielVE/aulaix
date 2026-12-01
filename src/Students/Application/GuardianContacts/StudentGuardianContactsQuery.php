<?php

declare(strict_types=1);

namespace AulaX\Students\Application\GuardianContacts;

/**
 * Public Application query for SPEC-019 Notifications (A-06, S-10): returns
 * guardian contact records linked to one or more students without any medical
 * or health fields.
 */
interface StudentGuardianContactsQuery
{
    /**
     * @param  list<int>  $studentIds
     * @return array<int, list<array{guardianId: int, accountId: ?int, name: string, email: ?string, isLegal: bool}>>
     */
    public function forStudents(array $studentIds, bool $onlyLegal = false): array;
}
