<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Settings;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Audit\Application\FieldChange;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Domain\ExchangeRate;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;

final readonly class UpdateBillingSettingsHandler
{
    public function __construct(
        private BillingAccess $access,
        private BillingSettingsRepository $settings,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(UpdateBillingSettingsCommand $command): void
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $rate = ($command->exchangeRateDecimal !== null && trim($command->exchangeRateDecimal) !== '')
            ? ExchangeRate::fromDecimalString($command->exchangeRateDecimal)
            : null;

        $this->transactions->run(function () use ($command, $rate): void {
            $current = $this->settings->current();
            $updated = $current->update($rate, $command->paymentInstructions, $command->actorId, $this->clock->now());

            $this->settings->save($updated);

            $changes = [];

            if ($current->exchangeRate?->scaled !== $updated->exchangeRate?->scaled) {
                $changes[] = FieldChange::of(
                    'exchange_rate',
                    $current->exchangeRate?->decimalInputString(),
                    $updated->exchangeRate?->decimalInputString(),
                );
            }

            if ($current->paymentInstructions !== $updated->paymentInstructions) {
                $changes[] = FieldChange::of('payment_instructions_updated', false, true);
            }

            if ($changes !== []) {
                $this->audit->record(AuditEvent::of(
                    'billing.settings.updated',
                    AuditSubject::of('billing_settings', 'institution'),
                    $changes,
                ));
            }
        });
    }
}
