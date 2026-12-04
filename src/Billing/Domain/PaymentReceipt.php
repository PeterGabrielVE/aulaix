<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Immutable internal payment receipt entity (non-fiscal, numbered sequentially per institution).
 */
final readonly class PaymentReceipt
{
    public const string STATUS_VALID = 'valid';

    public const string STATUS_VOIDED = 'voided';

    public const string NON_FISCAL_LEGEND = 'Recibo interno de pago — no constituye factura fiscal.';

    public function __construct(
        public ?int $id,
        public int $paymentId,
        public int $receiptNumber,
        public string $formattedNumber,
        public string $status,
        public string $pdfPath,
        public string $pdfSha256,
        public int $pdfBytes,
        public int $issuedBy,
        public DateTimeImmutable $issuedAt,
        public ?DateTimeImmutable $voidedAt = null,
        public ?string $voidReason = null,
    ) {
        if ($receiptNumber < 1) {
            throw BusinessRuleViolation::onField('receipt_number', 'El número de recibo debe ser positivo.');
        }

        if ($pdfBytes <= 0) {
            throw BusinessRuleViolation::onField('pdf_bytes', 'El archivo PDF del recibo no puede estar vacío.');
        }

        if (! in_array($status, [self::STATUS_VALID, self::STATUS_VOIDED], true)) {
            throw BusinessRuleViolation::onField('status', 'Estado de recibo no válido.');
        }
    }

    public static function formatNumber(int $number): string
    {
        return 'REC-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    public static function issue(
        int $paymentId,
        int $receiptNumber,
        string $pdfPath,
        string $pdfSha256,
        int $pdfBytes,
        int $issuedBy,
        DateTimeImmutable $issuedAt,
    ): self {
        return new self(
            id: null,
            paymentId: $paymentId,
            receiptNumber: $receiptNumber,
            formattedNumber: self::formatNumber($receiptNumber),
            status: self::STATUS_VALID,
            pdfPath: $pdfPath,
            pdfSha256: $pdfSha256,
            pdfBytes: $pdfBytes,
            issuedBy: $issuedBy,
            issuedAt: $issuedAt,
        );
    }

    public function void(string $reason, DateTimeImmutable $now): self
    {
        return new self(
            id: $this->id,
            paymentId: $this->paymentId,
            receiptNumber: $this->receiptNumber,
            formattedNumber: $this->formattedNumber,
            status: self::STATUS_VOIDED,
            pdfPath: $this->pdfPath,
            pdfSha256: $this->pdfSha256,
            pdfBytes: $this->pdfBytes,
            issuedBy: $this->issuedBy,
            issuedAt: $this->issuedAt,
            voidedAt: $now,
            voidReason: trim($reason),
        );
    }
}

