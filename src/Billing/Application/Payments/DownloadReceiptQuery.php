<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Payments;

use AulaX\Billing\Application\DTO\DownloadedBillingFile;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Shared\Domain\NotFound;

final readonly class DownloadReceiptQuery
{
    public function __construct(
        private BillingAccess $access,
        private BillingSchoolContextPort $school,
        private PaymentRepository $payments,
        private ReceiptRepository $receipts,
        private BillingFileStorage $storage,
    ) {}

    public function __invoke(int $actorId, int $paymentId): DownloadedBillingFile
    {
        $policy = $this->access->policyFor($actorId);
        $policy->assertEnabled();

        $payment = $this->payments->findById($paymentId)
            ?? throw new NotFound('Recibo no encontrado.');

        $isAuthorizedStaff = $policy->canView || $policy->canManage;

        if (! $isAuthorizedStaff && ! $this->school->isGuardianOfStudent($actorId, $payment->studentId)) {
            throw new NotFound('Recibo no encontrado.');
        }

        $receipt = $this->receipts->findByPaymentId($paymentId)
            ?? throw new NotFound('Recibo no encontrado.');

        $bytes = $this->storage->read($receipt->pdfPath)
            ?? throw new NotFound('Archivo de recibo no disponible.');

        return new DownloadedBillingFile(
            bytes: $bytes,
            mime: 'application/pdf',
            filename: "{$receipt->formattedNumber}.pdf",
        );
    }
}

