<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\Port;

use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Guardian identity, represented student profiles (strictly without health data
 * or private third-party contacts, EST-R08.2, R08.3, POR-R07.3) and corrections.
 */
interface GuardianIdentityPort
{
    /**
     * @return list<array{id: int, fullName: string, identification: string, status: string}>
     *
     * @throws AuthorizationDenied When the account is not linked to a guardian in the open institution.
     */
    public function representedStudents(int $accountId): array;

    /**
     * @return array{
     *     id: int,
     *     givenNames: string,
     *     familyNames: string,
     *     sex: string,
     *     birthDate: string,
     *     nationality: string,
     *     identificationType: string,
     *     identification: string,
     *     address: ?string,
     *     emergencyPhone: ?string,
     *     status: string,
     *     guardians: list<array{name: string, relationship: string, isLegal: bool}>
     * }
     *
     * @throws AuthorizationDenied When $accountId does not represent $studentId.
     */
    public function representedStudentProfile(int $accountId, int $studentId): array;

    /**
     * @return list<array{
     *     id: int,
     *     guardianName: string,
     *     studentName: ?string,
     *     text: string,
     *     status: string,
     *     submittedOn: string
     * }>
     */
    public function correctionsOf(int $accountId): array;
}
