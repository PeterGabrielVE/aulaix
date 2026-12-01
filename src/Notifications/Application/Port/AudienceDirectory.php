<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Port;

use AulaX\Notifications\Domain\AnnouncementAudience;

/**
 * Resolves recipients (staff by role, guardians of students, audience segments,
 * represented students) strictly via Application layers of neighboring modules (A-06).
 *
 * @phpstan-type RecipientContact array{accountId: ?int, email: ?string, name: string}
 */
interface AudienceDirectory
{
    /**
     * @param  list<string>  $roles
     * @return list<RecipientContact>
     */
    public function activeStaffByRoles(array $roles): array;

    /**
     * @param  list<int>  $accountIds
     * @return array<int, RecipientContact>
     */
    public function staffByAccountIds(array $accountIds): array;

    /**
     * @param  list<int>  $studentIds
     * @return list<RecipientContact>
     */
    public function guardiansOfStudents(array $studentIds, bool $onlyLegal = false): array;

    /**
     * Resolves coordinator accounts assigned to a specific grade in the active
     * school year, falling back to Director/Administrador if none is assigned
     * (SPEC-019 NOT-R03.2).
     *
     * @return list<RecipientContact>
     */
    public function coordinatorsForGradeOrLeadership(int $schoolYearId, string $gradeCode): array;

    /**
     * Resolves all recipients matching an AnnouncementAudience (guardians,
     * teachers, or both; NOT-R06.1).
     *
     * @return list<RecipientContact>
     */
    public function recipientsForAnnouncement(AnnouncementAudience $audience): array;

    /**
     * Whether $accountId is linked as a guardian in the active institution.
     */
    public function isGuardian(int $accountId): bool;

    /**
     * @return list<int> Student IDs represented by $accountId as a linked guardian.
     */
    public function representedStudentIds(int $accountId): array;

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{id: int, fullName: string, identification: string}>
     */
    public function studentIdentities(array $studentIds): array;
}
