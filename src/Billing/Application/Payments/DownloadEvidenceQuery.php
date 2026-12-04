<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Payments;

use AulaX\Billing\Application\DTO\DownloadedBillingFile;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Shared\Domain\NotFound;

final readonly class DownloadEvidenceQuery
{
    public function __construct(
        private BillingAccess $access,
        private BillingSchoolContextPort $school,
        private PaymentRepository $payments,
        private BillingFileStorage $storage,
    ) {}

    public function __invoke(int $actorId, int $paymentId): DownloadedBillingFile
    {
        $policy = $this->access->policyFor($actorId);
        $policy->assertEnabled();

        $payment = $this->payments->findById($paymentId)
            ?? throw new NotFound('Comprobante no encontrado.');

        $isAuthorizedStaff = $policy->canView || $policy->canManage;

        if (! $isAuthorizedStaff && ! $this->school->isGuardianOfStudent($actorId, $payment->studentId)) {
            throw new NotFound('Comprobante no encontrado.');
        }

        if ($payment->evidencePath === null || $payment->evidenceMime === null) {
            throw new NotFound('Este pago no tiene comprobante adjunto.');
        }

        $bytes = $this->storage->read($payment->evidencePath)
            ?? throw new NotFound('Archivo de comprobante no disponible.');

        $extension = match ($payment->evidenceMime) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        return new DownloadedBillingFile(
            bytes: $bytes,
            mime: $payment->evidenceMime,
            filename: "comprobante-pago-{$paymentId}.{$extension}",
        );
    }
}

