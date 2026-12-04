<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Payments;

use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\BillingNotifierPort;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Domain\Currency;
use AulaX\Billing\Domain\Exception\OverpaymentRejected;
use AulaX\Billing\Domain\ExchangeRate;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\MoneyVes;
use AulaX\Billing\Domain\Payment;
use AulaX\Billing\Domain\PaymentMethod;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\NotFound;
use DateTimeImmutable;

final readonly class ReportGuardianPaymentHandler
{
    public function __construct(
        private BillingAccess $access,
        private BillingSchoolContextPort $school,
        private BillingSettingsRepository $settings,
        private ChargeRepository $charges,
        private PaymentRepository $payments,
        private BillingFileStorage $storage,
        private BillingNotifierPort $notifier,
        private TransactionManager $transactions,
    ) {}

    public function __invoke(ReportGuardianPaymentCommand $command): int
    {
        $this->access->policyFor($command->guardianAccountId)->assertEnabled();

        if (! $this->school->isGuardianOfStudent($command->guardianAccountId, $command->studentId)) {
            throw new NotFound('Estudiante no encontrado.');
        }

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
                    ?? throw BusinessRuleViolation::onField('exchange_rate', 'Indica la tasa de cambio aplicada al pago en bolívares.');
            }
        }

        $paidOn = DateTimeImmutable::createFromFormat('!Y-m-d', trim($command->paidOn));

        if ($paidOn === false || $paidOn->format('Y-m-d') !== trim($command->paidOn)) {
            throw BusinessRuleViolation::onField('paid_on', 'Indica una fecha de pago válida (AAAA-MM-DD).');
        }

        $usdEquivalent = Payment::computeUsdEquivalent($currency, $originalCents, $exchangeRate);

        if ($command->allocations === []) {
            throw BusinessRuleViolation::onField('allocations', 'Selecciona al menos un cargo pendiente para reportar tu pago.');
        }

        $evidence = $command->evidenceRawBytes !== null
            ? $this->storage->storeEvidence($command->evidenceRawBytes)
            : null;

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
            $evidence,
            $chargeIds,
        ): int {
            $chargesById = $this->charges->lockByIds($chargeIds);

            if (count($chargesById) !== count($chargeIds)) {
                throw new NotFound('Alguno de los cargos seleccionados no existe.');
            }

            $schoolYearId = null;

            foreach ($chargesById as $charge) {
                if ($charge->studentId !== $command->studentId) {
                    throw new NotFound('Alguno de los cargos seleccionados no pertenece al estudiante.');
                }

                $schoolYearId ??= $charge->schoolYearId;

                if ($charge->schoolYearId !== $schoolYearId) {
                    throw BusinessRuleViolation::onField('allocations', 'Todos los cargos reportados deben corresponder al mismo año escolar.');
                }
            }

            $allocations = RecordDirectPaymentHandler::resolveAllocations($command->allocations, $chargesById, $usdEquivalent);

            // Validate allocations against current remaining balances (without mutating charges yet).
            foreach ($allocations as $allocation) {
                $charge = $chargesById[$allocation->chargeId];

                if (! $charge->status->isCollectible() || $allocation->amountUsd->cents > $charge->remaining()->cents) {
                    throw OverpaymentRejected::forCharge($allocation->chargeId);
                }
            }

            $payment = Payment::reportedByGuardian(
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
                guardianAccountId: $command->guardianAccountId,
                evidencePath: $evidence['path'] ?? null,
                evidenceMime: $evidence['mime'] ?? null,
                evidenceBytes: $evidence['bytes'] ?? null,
            );

            $paymentId = $this->payments->save($payment);

            $managers = $this->access->billingManagers();

            if ($managers !== []) {
                $student = $this->school->studentSummary($command->studentId, $schoolYearId);
                $studentName = $student['fullName'] ?? "Estudiante #{$command->studentId}";

                $this->notifier->notify(
                    title: 'Nuevo pago reportado por conciliar',
                    body: "Se reportó un pago de \$ {$usdEquivalent->format()} USD para {$studentName} (pendiente de verificación).",
                    actionUrl: "/pagos/estudiantes/{$command->studentId}",
                    recipients: $managers,
                    sourceType: 'billing_payment',
                    sourceId: $paymentId,
                );
            }

            return $paymentId;
        });
    }
}
