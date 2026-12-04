<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Payments;

use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ReceiptPdfRenderer;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Domain\Charge;
use AulaX\Billing\Domain\Currency;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\MoneyVes;
use AulaX\Billing\Domain\Payment;
use AulaX\Billing\Domain\PaymentReceipt;
use DateTimeImmutable;

/**
 * Reserves the institution's next sequential receipt number under row lock,
 * renders the immutable non-fiscal receipt PDF and persists it privately (PAG-R06.1).
 */
final readonly class ReceiptIssuer
{
    public function __construct(
        private BillingSettingsRepository $settings,
        private ReceiptRepository $receipts,
        private BillingFileStorage $storage,
        private ReceiptPdfRenderer $renderer,
        private BillingSchoolContextPort $school,
    ) {}

    /**
     * @param  array<int, Charge>  $chargesById
     */
    public function issueForApprovedPayment(
        Payment $payment,
        int $paymentId,
        array $chargesById,
        int $issuedBy,
        DateTimeImmutable $now,
    ): PaymentReceipt {
        $receiptNumber = $this->settings->reserveNextReceiptNumber();
        $formatted = PaymentReceipt::formatNumber($receiptNumber);
        $branding = $this->school->institutionBranding();
        $student = $this->school->studentSummary($payment->studentId, $payment->schoolYearId);

        $originalFormatted = $payment->currency === Currency::USD
            ? '$ '.MoneyUsd::fromCents($payment->originalAmountCents)->format()
            : 'Bs. '.MoneyVes::fromCents($payment->originalAmountCents)->format();

        $items = [];

        foreach ($payment->allocations as $allocation) {
            $charge = $chargesById[$allocation->chargeId] ?? null;
            $items[] = [
                'description' => $charge?->description ?? "Cargo #{$allocation->chargeId}",
                'periodKey' => $charge?->periodKey ?? '',
                'amountUsdFormatted' => '$ '.$allocation->amountUsd->format(),
            ];
        }

        $pdfBytes = $this->renderer->render([
            'formattedNumber' => $formatted,
            'issuedAt' => $now->format('d/m/Y H:i'),
            'institutionName' => $branding['name'],
            'institutionRif' => $branding['rif'],
            'institutionAddress' => $branding['address'],
            'logoDataUri' => $branding['logoDataUri'],
            'studentName' => $student['fullName'] ?? "Estudiante #{$payment->studentId}",
            'studentIdentification' => $student['identification'] ?? '',
            'studentSectionLabel' => $student['sectionLabel'] ?? null,
            'methodLabel' => $payment->method->label(),
            'currency' => $payment->currency->value,
            'originalAmountFormatted' => $originalFormatted,
            'exchangeRateFormatted' => $payment->exchangeRate?->format(),
            'usdEquivalentFormatted' => '$ '.$payment->usdEquivalent->format(),
            'reference' => $payment->reference,
            'paidOn' => $payment->paidOn->format('d/m/Y'),
            'items' => $items,
            'legend' => PaymentReceipt::NON_FISCAL_LEGEND,
        ]);

        $pdfPath = $this->storage->storeReceiptPdf($pdfBytes);
        $receipt = PaymentReceipt::issue(
            paymentId: $paymentId,
            receiptNumber: $receiptNumber,
            pdfPath: $pdfPath,
            pdfSha256: hash('sha256', $pdfBytes),
            pdfBytes: strlen($pdfBytes),
            issuedBy: $issuedBy,
            issuedAt: $now,
        );

        $id = $this->receipts->save($receipt);

        return new PaymentReceipt(
            id: $id,
            paymentId: $receipt->paymentId,
            receiptNumber: $receipt->receiptNumber,
            formattedNumber: $receipt->formattedNumber,
            status: $receipt->status,
            pdfPath: $receipt->pdfPath,
            pdfSha256: $receipt->pdfSha256,
            pdfBytes: $receipt->pdfBytes,
            issuedBy: $receipt->issuedBy,
            issuedAt: $receipt->issuedAt,
        );
    }
}

