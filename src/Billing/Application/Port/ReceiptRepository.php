<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\PaymentReceipt;

interface ReceiptRepository
{
    public function findByPaymentId(int $paymentId): ?PaymentReceipt;

    /**
     * @param  list<int>  $paymentIds
     * @return array<int, PaymentReceipt> Indexed by paymentId
     */
    public function byPaymentIds(array $paymentIds): array;

    public function save(PaymentReceipt $receipt): int;
}

