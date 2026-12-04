<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure\Persistence;

use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Domain\BillingSettings;
use AulaX\Billing\Domain\ExchangeRate;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentBillingSettingsRepository implements BillingSettingsRepository
{
    public function current(): BillingSettings
    {
        $row = DB::table('billing_settings')->first();

        if ($row === null) {
            return BillingSettings::defaults();
        }

        return new BillingSettings(
            exchangeRate: $row->exchange_rate_scaled !== null ? ExchangeRate::fromScaled((int) $row->exchange_rate_scaled) : null,
            exchangeRateUpdatedAt: $row->exchange_rate_updated_at !== null ? new DateTimeImmutable((string) $row->exchange_rate_updated_at) : null,
            paymentInstructions: $row->payment_instructions !== null ? (string) $row->payment_instructions : null,
            nextReceiptNumber: (int) $row->next_receipt_number,
            updatedBy: $row->updated_by !== null ? (int) $row->updated_by : null,
        );
    }

    public function save(BillingSettings $settings): void
    {
        $existing = DB::table('billing_settings')->first();
        $now = now()->format('Y-m-d H:i:s');

        $payload = [
            'exchange_rate_scaled' => $settings->exchangeRate?->scaled,
            'exchange_rate_updated_at' => $settings->exchangeRateUpdatedAt?->format('Y-m-d H:i:s'),
            'payment_instructions' => $settings->paymentInstructions,
            'updated_by' => $settings->updatedBy,
            'updated_at' => $now,
        ];

        if ($existing === null) {
            DB::table('billing_settings')->insert($payload + [
                'next_receipt_number' => $settings->nextReceiptNumber,
                'created_at' => $now,
            ]);

            return;
        }

        DB::table('billing_settings')->where('id', $existing->id)->update($payload);
    }

    public function reserveNextReceiptNumber(): int
    {
        $now = now()->format('Y-m-d H:i:s');

        // Ensure the institution's singleton settings row exists before locking it (concurrency-safe).
        DB::statement(
            'INSERT INTO billing_settings (next_receipt_number, created_at, updated_at) VALUES (1, ?, ?) ON CONFLICT (institution_id) DO NOTHING',
            [$now, $now],
        );

        $row = DB::table('billing_settings')->lockForUpdate()->first();
        $assigned = (int) $row->next_receipt_number;

        DB::table('billing_settings')
            ->where('id', $row->id)
            ->update([
                'next_receipt_number' => $assigned + 1,
                'updated_at' => $now,
            ]);

        return $assigned;
    }
}

