<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\Payment;

interface PaymentRepository
{
    public function findById(int $paymentId): ?Payment;

    /**
     * Locks and returns the payment row (`FOR UPDATE`) to prevent double approval/rejection.
     */
    public function lockById(int $paymentId): ?Payment;

    /**
     * @return list<Payment>
     */
    public function forStudentInYear(int $studentId, int $schoolYearId): array;

    /**
     * @return list<Payment>
     */
    public function pendingVerificationForYear(int $schoolYearId): array;

    public function countPendingVerificationForYear(int $schoolYearId): int;

    public function save(Payment $payment): int;
}

