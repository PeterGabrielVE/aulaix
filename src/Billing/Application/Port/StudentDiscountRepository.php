<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\StudentDiscount;

interface StudentDiscountRepository
{
    public function findById(int $discountId): ?StudentDiscount;

    /**
     * @return list<StudentDiscount>
     */
    public function activeForStudentInYear(int $schoolYearId, int $studentId): array;

    /**
     * @param  list<int>  $studentIds
     * @return array<int, list<StudentDiscount>>
     */
    public function activeForStudentsInYear(int $schoolYearId, array $studentIds): array;

    public function save(StudentDiscount $discount): int;
}

