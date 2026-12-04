<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure\Persistence;

use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Domain\Charge;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\MoneyUsd;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentChargeRepository implements ChargeRepository
{
    public function findById(int $chargeId): ?Charge
    {
        $row = DB::table('billing_charges')->where('id', $chargeId)->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function lockByIds(array $chargeIds): array
    {
        $ids = array_values(array_unique($chargeIds));

        if ($ids === []) {
            return [];
        }

        sort($ids);

        $rows = DB::table('billing_charges')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $mapped = [];

        foreach ($rows as $row) {
            $charge = self::hydrate($row);
            $mapped[$charge->id] = $charge;
        }

        return $mapped;
    }

    public function studentIdsWithActiveCharge(int $conceptId, string $periodKey, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        return DB::table('billing_charges')
            ->where('concept_id', $conceptId)
            ->where('period_key', $periodKey)
            ->where('status', '<>', ChargeStatus::Voided->value)
            ->whereIn('student_id', $studentIds)
            ->pluck('student_id')
            ->map(fn (mixed $id) => (int) $id)
            ->all();
    }

    public function forStudentInYear(int $studentId, int $schoolYearId): array
    {
        return DB::table('billing_charges')
            ->where('student_id', $studentId)
            ->where('school_year_id', $schoolYearId)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (object $row) => self::hydrate($row))
            ->all();
    }

    public function forSchoolYear(int $schoolYearId): array
    {
        return DB::table('billing_charges')
            ->where('school_year_id', $schoolYearId)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (object $row) => self::hydrate($row))
            ->all();
    }

    public function saveMany(array $charges): void
    {
        if ($charges === []) {
            return;
        }

        $now = now()->format('Y-m-d H:i:s');
        $rows = [];

        foreach ($charges as $charge) {
            $rows[] = [
                'school_year_id' => $charge->schoolYearId,
                'student_id' => $charge->studentId,
                'concept_id' => $charge->conceptId,
                'period_key' => $charge->periodKey,
                'description' => $charge->description,
                'due_date' => $charge->dueDate->format('Y-m-d'),
                'base_amount_usd_cents' => $charge->baseAmount->cents,
                'discount_amount_usd_cents' => $charge->discountAmount->cents,
                'net_amount_usd_cents' => $charge->netAmount->cents,
                'paid_amount_usd_cents' => $charge->paidAmount->cents,
                'status' => $charge->status->value,
                'voided_at' => $charge->voidedAt?->format('Y-m-d H:i:s'),
                'voided_by' => $charge->voidedBy,
                'void_reason' => $charge->voidReason,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('billing_charges')->insert($chunk);
        }
    }

    public function save(Charge $charge): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $payload = [
            'school_year_id' => $charge->schoolYearId,
            'student_id' => $charge->studentId,
            'concept_id' => $charge->conceptId,
            'period_key' => $charge->periodKey,
            'description' => $charge->description,
            'due_date' => $charge->dueDate->format('Y-m-d'),
            'base_amount_usd_cents' => $charge->baseAmount->cents,
            'discount_amount_usd_cents' => $charge->discountAmount->cents,
            'net_amount_usd_cents' => $charge->netAmount->cents,
            'paid_amount_usd_cents' => $charge->paidAmount->cents,
            'status' => $charge->status->value,
            'voided_at' => $charge->voidedAt?->format('Y-m-d H:i:s'),
            'voided_by' => $charge->voidedBy,
            'void_reason' => $charge->voidReason,
            'updated_at' => $now,
        ];

        if ($charge->id === null) {
            return (int) DB::table('billing_charges')->insertGetId($payload + ['created_at' => $now]);
        }

        DB::table('billing_charges')->where('id', $charge->id)->update($payload);

        return $charge->id;
    }

    private static function hydrate(object $row): Charge
    {
        return new Charge(
            id: (int) $row->id,
            schoolYearId: (int) $row->school_year_id,
            studentId: (int) $row->student_id,
            conceptId: (int) $row->concept_id,
            periodKey: (string) $row->period_key,
            description: (string) $row->description,
            dueDate: new DateTimeImmutable((string) $row->due_date),
            baseAmount: MoneyUsd::fromCents((int) $row->base_amount_usd_cents),
            discountAmount: MoneyUsd::fromCents((int) $row->discount_amount_usd_cents),
            netAmount: MoneyUsd::fromCents((int) $row->net_amount_usd_cents),
            paidAmount: MoneyUsd::fromCents((int) $row->paid_amount_usd_cents),
            status: ChargeStatus::from((string) $row->status),
            voidedAt: $row->voided_at !== null ? new DateTimeImmutable((string) $row->voided_at) : null,
            voidedBy: $row->voided_by !== null ? (int) $row->voided_by : null,
            voidReason: $row->void_reason !== null ? (string) $row->void_reason : null,
        );
    }
}

