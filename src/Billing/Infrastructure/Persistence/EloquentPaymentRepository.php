<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure\Persistence;

use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Domain\Currency;
use AulaX\Billing\Domain\ExchangeRate;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\Payment;
use AulaX\Billing\Domain\PaymentAllocation;
use AulaX\Billing\Domain\PaymentMethod;
use AulaX\Billing\Domain\PaymentStatus;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentPaymentRepository implements PaymentRepository
{
    public function findById(int $paymentId): ?Payment
    {
        $row = DB::table('billing_payments')->where('id', $paymentId)->first();

        if ($row === null) {
            return null;
        }

        return $this->hydrateMany([$row])[0];
    }

    public function lockById(int $paymentId): ?Payment
    {
        $row = DB::table('billing_payments')->where('id', $paymentId)->lockForUpdate()->first();

        if ($row === null) {
            return null;
        }

        return $this->hydrateMany([$row])[0];
    }

    public function forStudentInYear(int $studentId, int $schoolYearId): array
    {
        $rows = DB::table('billing_payments')
            ->where('student_id', $studentId)
            ->where('school_year_id', $schoolYearId)
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get()
            ->all();

        return $this->hydrateMany($rows);
    }

    public function pendingVerificationForYear(int $schoolYearId): array
    {
        $rows = DB::table('billing_payments')
            ->where('school_year_id', $schoolYearId)
            ->where('status', PaymentStatus::PendingVerification->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->all();

        return $this->hydrateMany($rows);
    }

    public function countPendingVerificationForYear(int $schoolYearId): int
    {
        return (int) DB::table('billing_payments')
            ->where('school_year_id', $schoolYearId)
            ->where('status', PaymentStatus::PendingVerification->value)
            ->count();
    }

    public function save(Payment $payment): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $payload = [
            'school_year_id' => $payment->schoolYearId,
            'student_id' => $payment->studentId,
            'source' => $payment->source,
            'status' => $payment->status->value,
            'method' => $payment->method->value,
            'currency' => $payment->currency->value,
            'original_amount_cents' => $payment->originalAmountCents,
            'exchange_rate_scaled' => $payment->exchangeRate?->scaled,
            'usd_equivalent_cents' => $payment->usdEquivalent->cents,
            'reference' => $payment->reference,
            'paid_on' => $payment->paidOn->format('Y-m-d'),
            'notes' => $payment->notes,
            'evidence_path' => $payment->evidencePath,
            'evidence_mime' => $payment->evidenceMime,
            'evidence_bytes' => $payment->evidenceBytes,
            'submitted_by' => $payment->submittedBy,
            'reviewed_by' => $payment->reviewedBy,
            'reviewed_at' => $payment->reviewedAt?->format('Y-m-d H:i:s'),
            'rejection_reason' => $payment->rejectionReason,
            'voided_by' => $payment->voidedBy,
            'voided_at' => $payment->voidedAt?->format('Y-m-d H:i:s'),
            'void_reason' => $payment->voidReason,
            'updated_at' => $now,
        ];

        if ($payment->id === null) {
            $paymentId = (int) DB::table('billing_payments')->insertGetId($payload + ['created_at' => $now]);

            $allocationRows = array_map(fn (PaymentAllocation $a) => [
                'payment_id' => $paymentId,
                'charge_id' => $a->chargeId,
                'amount_usd_cents' => $a->amountUsd->cents,
                'created_at' => $now,
                'updated_at' => $now,
            ], $payment->allocations);

            DB::table('billing_payment_allocations')->insert($allocationRows);

            return $paymentId;
        }

        DB::table('billing_payments')->where('id', $payment->id)->update($payload);

        return $payment->id;
    }

    /**
     * @param  list<object>  $rows
     * @return list<Payment>
     */
    private function hydrateMany(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(fn (object $r) => (int) $r->id, $rows);
        $allocationsByPayment = [];

        foreach (DB::table('billing_payment_allocations')
            ->whereIn('payment_id', $ids)
            ->orderBy('id')
            ->get() as $allocRow) {
            $allocationsByPayment[(int) $allocRow->payment_id][] = new PaymentAllocation(
                chargeId: (int) $allocRow->charge_id,
                amountUsd: MoneyUsd::fromCents((int) $allocRow->amount_usd_cents),
            );
        }

        $result = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $result[] = new Payment(
                id: $id,
                schoolYearId: (int) $row->school_year_id,
                studentId: (int) $row->student_id,
                source: (string) $row->source,
                status: PaymentStatus::from((string) $row->status),
                method: PaymentMethod::from((string) $row->method),
                currency: Currency::from((string) $row->currency),
                originalAmountCents: (int) $row->original_amount_cents,
                exchangeRate: $row->exchange_rate_scaled !== null ? ExchangeRate::fromScaled((int) $row->exchange_rate_scaled) : null,
                usdEquivalent: MoneyUsd::fromCents((int) $row->usd_equivalent_cents),
                reference: $row->reference !== null ? (string) $row->reference : null,
                paidOn: new DateTimeImmutable((string) $row->paid_on),
                notes: $row->notes !== null ? (string) $row->notes : null,
                allocations: $allocationsByPayment[$id] ?? [],
                submittedBy: (int) $row->submitted_by,
                evidencePath: $row->evidence_path !== null ? (string) $row->evidence_path : null,
                evidenceMime: $row->evidence_mime !== null ? (string) $row->evidence_mime : null,
                evidenceBytes: $row->evidence_bytes !== null ? (int) $row->evidence_bytes : null,
                reviewedBy: $row->reviewed_by !== null ? (int) $row->reviewed_by : null,
                reviewedAt: $row->reviewed_at !== null ? new DateTimeImmutable((string) $row->reviewed_at) : null,
                rejectionReason: $row->rejection_reason !== null ? (string) $row->rejection_reason : null,
                voidedBy: $row->voided_by !== null ? (int) $row->voided_by : null,
                voidedAt: $row->voided_at !== null ? new DateTimeImmutable((string) $row->voided_at) : null,
                voidReason: $row->void_reason !== null ? (string) $row->void_reason : null,
            );
        }

        return $result;
    }
}

