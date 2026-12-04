<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Payments;

final readonly class ReportGuardianPaymentCommand
{
    /**
     * @param  list<array{chargeId: int, amountUsd?: ?string}>  $allocations
     */
    public function __construct(
        public int $guardianAccountId,
        public int $studentId,
        public string $method,
        public string $currency,
        public string $amountDecimal,
        public ?string $exchangeRateDecimal,
        public ?string $reference,
        public string $paidOn,
        public ?string $notes,
        public array $allocations,
        public ?string $evidenceRawBytes = null,
    ) {}
}

