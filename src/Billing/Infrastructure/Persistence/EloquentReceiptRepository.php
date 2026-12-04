<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure\Persistence;

use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Domain\PaymentReceipt;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentReceiptRepository implements ReceiptRepository
{
    public function findByPaymentId(int $paymentId): ?PaymentReceipt
    {
        $row = DB::table('billing_receipts')->where('payment_id', $paymentId)->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function byPaymentIds(array $paymentIds): array
    {
        if ($paymentIds === []) {
            return [];
        }

        $out = [];

        foreach (DB::table('billing_receipts')->whereIn('payment_id', $paymentIds)->get() as $row) {
            $receipt = self::hydrate($row);
            $out[$receipt->paymentId] = $receipt;
        }

        return $out;
    }

    public function save(PaymentReceipt $receipt): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $payload = [
            'payment_id' => $receipt->paymentId,
            'receipt_number' => $receipt->receiptNumber,
            'formatted_number' => $receipt->formattedNumber,
            'status' => $receipt->status,
            'pdf_path' => $receipt->pdfPath,
            'pdf_sha256' => $receipt->pdfSha256,
            'pdf_bytes' => $receipt->pdfBytes,
            'issued_by' => $receipt->issuedBy,
            'issued_at' => $receipt->issuedAt->format('Y-m-d H:i:s'),
            'voided_at' => $receipt->voidedAt?->format('Y-m-d H:i:s'),
            'void_reason' => $receipt->voidReason,
            'updated_at' => $now,
        ];

        if ($receipt->id === null) {
            return (int) DB::table('billing_receipts')->insertGetId($payload + ['created_at' => $now]);
        }

        DB::table('billing_receipts')->where('id', $receipt->id)->update($payload);

        return $receipt->id;
    }

    private static function hydrate(object $row): PaymentReceipt
    {
        return new PaymentReceipt(
            id: (int) $row->id,
            paymentId: (int) $row->payment_id,
            receiptNumber: (int) $row->receipt_number,
            formattedNumber: (string) $row->formatted_number,
            status: (string) $row->status,
            pdfPath: (string) $row->pdf_path,
            pdfSha256: (string) $row->pdf_sha256,
            pdfBytes: (int) $row->pdf_bytes,
            issuedBy: (int) $row->issued_by,
            issuedAt: new DateTimeImmutable((string) $row->issued_at),
            voidedAt: $row->voided_at !== null ? new DateTimeImmutable((string) $row->voided_at) : null,
            voidReason: $row->void_reason !== null ? (string) $row->void_reason : null,
        );
    }
}

