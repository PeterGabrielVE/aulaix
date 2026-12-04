<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Payments;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Audit\Application\FieldChange;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingNotifierPort;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Domain\Charge;
use AulaX\Billing\Domain\Currency;
use AulaX\Billing\Domain\Exception\OverpaymentRejected;
use AulaX\Billing\Domain\ExchangeRate;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\MoneyVes;
use AulaX\Billing\Domain\Payment;
use AulaX\Billing\Domain\PaymentAllocation;
use AulaX\Billing\Domain\PaymentMethod;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;
use AulaX\Shared\Domain\NotFound;
use DateTimeImmutable;

final readonly class RecordDirectPaymentHandler
{
    public function __construct(
        private BillingAccess $access,
        private BillingSettingsRepository $settings,
        private ChargeRepository $charges,
        private PaymentRepository $payments,
        private ReceiptIssuer $receiptIssuer,
        private BillingSchoolContextPort $school,
        private BillingNotifierPort $notifier,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(RecordDirectPaymentCommand $command): int
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $method = PaymentMethod::fromInput($command->method);
        $currency = Currency::fromInput($command->currency);
        $originalCents = $currency === Currency::USD
            ? MoneyUsd::fromDecimalString($command->amountDecimal, 'amount')->cents
            : MoneyVes::fromDecimalString($command->amountDecimal, 'amount')->cents;

        $exchangeRate = null;

        if ($currency === Currency::VES) {
            if ($command->exchangeRateDecimal !== null && trim($command->exchangeRateDecimal) !== '') {
                $exchangeRate = ExchangeRate::fromDecimalString($command->exchangeRateDecimal);
            } else {
                $exchangeRate = $this->settings->current()->exchangeRate
                    ?? throw BusinessRuleViolation::onField('exchange_rate', 'Indica la tasa de cambio aplicada o configúrala primero en el plantel.');
            }
        }

        $paidOn = DateTimeImmutable::createFromFormat('!Y-m-d', trim($command->paidOn));

        if ($paidOn === false || $paidOn->format('Y-m-d') !== trim($command->paidOn)) {
            throw BusinessRuleViolation::onField('paid_on', 'Indica una fecha de pago válida (AAAA-MM-DD).');
        }

        $usdEquivalent = Payment::computeUsdEquivalent($currency, $originalCents, $exchangeRate);

        if ($command->allocations === []) {
            throw BusinessRuleViolation::onField('allocations', 'Selecciona al menos un cargo para registrar el pago.');
        }

        $chargeIds = array_values(array_unique(array_map(fn (array $a) => (int) $a['chargeId'], $command->allocations)));
        sort($chargeIds);

        return $this->transactions->run(function () use (
            $command,
            $method,
            $currency,
            $originalCents,
            $exchangeRate,
            $usdEquivalent,
            $paidOn,
            $chargeIds,
        ): int {
            $lockedCharges = $this->charges->lockByIds($chargeIds);

            if (count($lockedCharges) !== count($chargeIds)) {
                throw new NotFound('Alguno de los cargos seleccionados no existe.');
            }

            $schoolYearId = null;

            foreach ($lockedCharges as $charge) {
                if ($charge->studentId !== $command->studentId) {
                    throw BusinessRuleViolation::onField('allocations', 'Todos los cargos deben pertenecer al estudiante seleccionado.');
                }

                $schoolYearId ??= $charge->schoolYearId;

                if ($charge->schoolYearId !== $schoolYearId) {
                    throw BusinessRuleViolation::onField('allocations', 'Todos los cargos de un pago deben pertenecer al mismo año escolar.');
                }
            }

            $allocations = self::resolveAllocations($command->allocations, $lockedCharges, $usdEquivalent);
            $now = $this->clock->now();

            $payment = Payment::directFromCashier(
                schoolYearId: $schoolYearId,
                studentId: $command->studentId,
                method: $method,
                currency: $currency,
                originalAmountCents: $originalCents,
                exchangeRate: $exchangeRate,
                reference: $command->reference,
                paidOn: $paidOn,
                notes: $command->notes,
                allocations: $allocations,
                actorId: $command->actorId,
                now: $now,
            );

            $updatedCharges = [];

            foreach ($allocations as $allocation) {
                $updatedCharges[$allocation->chargeId] = $lockedCharges[$allocation->chargeId]->applyPayment($allocation->amountUsd);
            }

            foreach ($updatedCharges as $updatedCharge) {
                $this->charges->save($updatedCharge);
            }

            $paymentId = $this->payments->save($payment);
            $receipt = $this->receiptIssuer->issueForApprovedPayment($payment, $paymentId, $updatedCharges, $command->actorId, $now);

            $this->audit->record(AuditEvent::of(
                'billing.payment.recorded',
                AuditSubject::of('billing_payment', $paymentId),
                [
                    FieldChange::of('student_id', null, $command->studentId),
                    FieldChange::of('currency', null, $currency->value),
                    FieldChange::of('usd_equivalent_cents', null, $usdEquivalent->cents),
                    FieldChange::of('receipt_number', null, $receipt->formattedNumber),
                ],
            ));

            $guardians = $this->school->guardiansOfStudent($command->studentId);

            if ($guardians !== []) {
                $this->notifier->notify(
                    title: "Recibo de pago {$receipt->formattedNumber}",
                    body: "Se registró un pago de \$ {$usdEquivalent->format()} USD. Tu recibo interno ya está disponible en el portal.",
                    actionUrl: "/mis-representados/{$command->studentId}/pagos",
                    recipients: $guardians,
                    sourceType: 'billing_payment',
                    sourceId: $paymentId,
                );
            }

            return $paymentId;
        });
    }

    /**
     * Resolves explicit allocations or auto-distributes $usdEquivalent across the selected charges in order.
     *
     * @param  list<array{chargeId: int, amountUsd?: ?string}>  $rawAllocations
     * @param  array<int, Charge>  $chargesById
     * @return list<PaymentAllocation>
     */
    public static function resolveAllocations(array $rawAllocations, array $chargesById, MoneyUsd $usdEquivalent): array
    {
        $hasExplicitAmounts = false;

        foreach ($rawAllocations as $item) {
            if (isset($item['amountUsd']) && trim((string) $item['amountUsd']) !== '') {
                $hasExplicitAmounts = true;
                break;
            }
        }

        if ($hasExplicitAmounts) {
            $result = [];

            foreach ($rawAllocations as $item) {
                $chargeId = (int) $item['chargeId'];
                $amount = MoneyUsd::fromDecimalString((string) ($item['amountUsd'] ?? '0'), 'allocations');
                $result[] = new PaymentAllocation($chargeId, $amount);
            }

            return $result;
        }

        // Auto-distribute in order across the selected charges without exceeding any remaining balance.
        $left = $usdEquivalent->cents;
        $result = [];

        foreach ($rawAllocations as $item) {
            if ($left <= 0) {
                break;
            }

            $chargeId = (int) $item['chargeId'];
            $charge = $chargesById[$chargeId] ?? null;

            if ($charge === null || ! $charge->status->isCollectible()) {
                throw OverpaymentRejected::forCharge($chargeId);
            }

            $take = min($left, $charge->remaining()->cents);

            if ($take > 0) {
                $result[] = new PaymentAllocation($chargeId, MoneyUsd::fromCents($take));
                $left -= $take;
            }
        }

        if ($left > 0 || $result === []) {
            throw OverpaymentRejected::forCharge((int) $rawAllocations[0]['chargeId']);
        }

        return $result;
    }
}
