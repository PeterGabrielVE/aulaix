<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure\Persistence;

use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Domain\FeeConcept;
use AulaX\Billing\Domain\FeeConceptType;
use AulaX\Billing\Domain\MoneyUsd;
use Illuminate\Support\Facades\DB;

final readonly class EloquentFeeConceptRepository implements FeeConceptRepository
{
    public function findById(int $conceptId): ?FeeConcept
    {
        $row = DB::table('billing_fee_concepts')->where('id', $conceptId)->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function existsByNameInYear(int $schoolYearId, string $name, ?int $ignoreId = null): bool
    {
        return DB::table('billing_fee_concepts')
            ->where('school_year_id', $schoolYearId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '<>', $ignoreId))
            ->exists();
    }

    public function forSchoolYear(int $schoolYearId): array
    {
        return DB::table('billing_fee_concepts')
            ->where('school_year_id', $schoolYearId)
            ->orderByDesc('active')
            ->orderBy('name')
            ->get()
            ->map(fn (object $row) => self::hydrate($row))
            ->all();
    }

    public function save(FeeConcept $concept): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $payload = [
            'school_year_id' => $concept->schoolYearId,
            'name' => $concept->name,
            'type' => $concept->type->value,
            'amount_usd_cents' => $concept->amountUsd->cents,
            'scope_type' => $concept->scopeType,
            'scope_values' => json_encode($concept->scopeValues, JSON_THROW_ON_ERROR),
            'due_day' => $concept->dueDay,
            'active' => $concept->active,
            'updated_at' => $now,
        ];

        if ($concept->id === null) {
            return (int) DB::table('billing_fee_concepts')->insertGetId($payload + ['created_at' => $now]);
        }

        DB::table('billing_fee_concepts')->where('id', $concept->id)->update($payload);

        return $concept->id;
    }

    private static function hydrate(object $row): FeeConcept
    {
        $decoded = json_decode((string) $row->scope_values, true);

        return new FeeConcept(
            id: (int) $row->id,
            schoolYearId: (int) $row->school_year_id,
            name: (string) $row->name,
            type: FeeConceptType::from((string) $row->type),
            amountUsd: MoneyUsd::fromCents((int) $row->amount_usd_cents),
            scopeType: (string) $row->scope_type,
            scopeValues: is_array($decoded) ? array_values(array_map('strval', $decoded)) : [],
            dueDay: $row->due_day !== null ? (int) $row->due_day : null,
            active: (bool) $row->active,
        );
    }
}

