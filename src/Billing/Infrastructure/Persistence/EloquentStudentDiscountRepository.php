<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure\Persistence;

use AulaX\Billing\Application\Port\StudentDiscountRepository;
use AulaX\Billing\Domain\DiscountType;
use AulaX\Billing\Domain\StudentDiscount;
use Illuminate\Support\Facades\DB;

final readonly class EloquentStudentDiscountRepository implements StudentDiscountRepository
{
    public function findById(int $discountId): ?StudentDiscount
    {
        $row = DB::table('billing_student_discounts')->where('id', $discountId)->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function activeForStudentInYear(int $schoolYearId, int $studentId): array
    {
        return DB::table('billing_student_discounts')
            ->where('school_year_id', $schoolYearId)
            ->where('student_id', $studentId)
            ->where('active', true)
            ->orderBy('id')
            ->get()
            ->map(fn (object $row) => self::hydrate($row))
            ->all();
    }

    public function activeForStudentsInYear(int $schoolYearId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $grouped = [];

        foreach (DB::table('billing_student_discounts')
            ->where('school_year_id', $schoolYearId)
            ->whereIn('student_id', $studentIds)
            ->where('active', true)
            ->orderBy('id')
            ->get() as $row) {
            $discount = self::hydrate($row);
            $grouped[$discount->studentId][] = $discount;
        }

        return $grouped;
    }

    public function save(StudentDiscount $discount): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $payload = [
            'school_year_id' => $discount->schoolYearId,
            'student_id' => $discount->studentId,
            'concept_id' => $discount->conceptId,
            'discount_type' => $discount->discountType->value,
            'value' => $discount->value,
            'reason' => $discount->reason,
            'active' => $discount->active,
            'created_by' => $discount->createdBy,
            'updated_at' => $now,
        ];

        if ($discount->id === null) {
            return (int) DB::table('billing_student_discounts')->insertGetId($payload + ['created_at' => $now]);
        }

        DB::table('billing_student_discounts')->where('id', $discount->id)->update($payload);

        return $discount->id;
    }

    private static function hydrate(object $row): StudentDiscount
    {
        return new StudentDiscount(
            id: (int) $row->id,
            schoolYearId: (int) $row->school_year_id,
            studentId: (int) $row->student_id,
            conceptId: $row->concept_id !== null ? (int) $row->concept_id : null,
            discountType: DiscountType::from((string) $row->discount_type),
            value: (int) $row->value,
            reason: (string) $row->reason,
            active: (bool) $row->active,
            createdBy: (int) $row->created_by,
        );
    }
}

