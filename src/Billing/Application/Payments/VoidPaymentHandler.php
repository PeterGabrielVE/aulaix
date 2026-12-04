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
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;
use AulaX\Shared\Domain\NotFound;

final readonly class VoidPaymentHandler
{
    public function __construct(
        private BillingAccess $access,
        private PaymentRepository $payments,
        private ChargeRepository $charges,
        private ReceiptRepository $receipts,
        private BillingSchoolContextPort $school,
        private BillingNotifierPort $notifier,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(VoidPaymentCommand $command): void
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $this->transactions->run(function () use ($command): void {
            $payment = $this->payments->lockById($command->paymentId)
                ?? throw new NotFound('Pago no encontrado.');

            $now = $this->clock->now();
            $voided = $payment->void($command->actorId, $command->reason, $now);

            $chargeIds = array_values(array_map(fn ($a) => $a->chargeId, $payment->allocations));
            sort($chargeIds);
            $lockedCharges = $this->charges->lockByIds($chargeIds);

            foreach ($payment->allocations as $allocation) {
                $charge = $lockedCharges[$allocation->chargeId]
                    ?? throw new NotFound("Cargo #{$allocation->chargeId} no encontrado.");
                $this->charges->save($charge->revertPayment($allocation->amountUsd));
            }

            $this->payments->save($voided);

            $receipt = $this->receipts->findByPaymentId($payment->id ?? 0);

            if ($receipt !== null) {
                $this->receipts->save($receipt->void($command->reason, $now));
            }

            $this->audit->record(AuditEvent::of(
                'billing.payment.voided',
                AuditSubject::of('billing_payment', $payment->id ?? 0),
                [
                    FieldChange::of('status', $payment->status->value, $voided->status->value),
                    FieldChange::of('usd_equivalent_cents', $payment->usdEquivalent->cents, 0),
                    FieldChange::of('reason', null, $voided->voidReason),
                ],
            ));

            $guardians = $this->school->guardiansOfStudent($payment->studentId);

            if ($guardians !== []) {
                $receiptRef = $receipt !== null ? " ({$receipt->formattedNumber})" : '';
                $this->notifier->notify(
                    title: "Pago anulado{$receiptRef}",
                    body: "Se anuló el pago registrado por \$ {$payment->usdEquivalent->format()} USD. Motivo: {$voided->voidReason}",
                    actionUrl: "/mis-representados/{$payment->studentId}/pagos",
                    recipients: $guardians,
                    sourceType: 'billing_payment',
                    sourceId: $payment->id,
                );
            }
        });
    }
}
