<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\Charge;

interface ChargeRepository
{
    public function findById(int $chargeId): ?Charge;

    /**
     * Locks and returns the requested charges ordered ascending by id (`FOR UPDATE`, ADR 0019).
     *
     * @param  list<int>  $chargeIds
     * @return array<int, Charge> Indexed by chargeId
     */
    public function lockByIds(array $chargeIds): array;

    /**
     * Student IDs that already have a non-voided charge for this concept and period.
     *
     * @param  list<int>  $studentIds
     * @return list<int>
     */
    public function studentIdsWithActiveCharge(int $conceptId, string $periodKey, array $studentIds): array;

    /**
     * @return list<Charge>
     */
    public function forStudentInYear(int $studentId, int $schoolYearId): array;

    /**
     * @return list<Charge>
     */
    public function forSchoolYear(int $schoolYearId): array;

    /**
     * @param  list<Charge>  $charges
     */
    public function saveMany(array $charges): void;

    public function save(Charge $charge): int;
}

