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
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;
use AulaX\Shared\Domain\NotFound;

final readonly class ApprovePaymentHandler
{
    public function __construct(
        private BillingAccess $access,
        private PaymentRepository $payments,
        private ChargeRepository $charges,
        private ReceiptIssuer $receiptIssuer,
        private BillingSchoolContextPort $school,
        private BillingNotifierPort $notifier,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(ApprovePaymentCommand $command): int
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        return $this->transactions->run(function () use ($command): int {
            $payment = $this->payments->lockById($command->paymentId)
                ?? throw new NotFound('Pago no encontrado.');

            $now = $this->clock->now();
            $approved = $payment->approve($command->actorId, $now);

            $chargeIds = array_values(array_map(fn ($a) => $a->chargeId, $payment->allocations));
            sort($chargeIds);
            $lockedCharges = $this->charges->lockByIds($chargeIds);

            $updatedCharges = [];

            foreach ($payment->allocations as $allocation) {
                $charge = $lockedCharges[$allocation->chargeId]
                    ?? throw new NotFound("Cargo #{$allocation->chargeId} no encontrado.");
                $updatedCharges[$allocation->chargeId] = $charge->applyPayment($allocation->amountUsd);
            }

            foreach ($updatedCharges as $updatedCharge) {
                $this->charges->save($updatedCharge);
            }

            $this->payments->save($approved);
            $receipt = $this->receiptIssuer->issueForApprovedPayment($approved, $payment->id ?? 0, $updatedCharges, $command->actorId, $now);

            $this->audit->record(AuditEvent::of(
                'billing.payment.approved',
                AuditSubject::of('billing_payment', $payment->id ?? 0),
                [
                    FieldChange::of('status', $payment->status->value, $approved->status->value),
                    FieldChange::of('usd_equivalent_cents', $payment->usdEquivalent->cents, $approved->usdEquivalent->cents),
                    FieldChange::of('receipt_number', null, $receipt->formattedNumber),
                ],
            ));

            $guardians = $this->school->guardiansOfStudent($payment->studentId);

            if ($guardians !== []) {
                $this->notifier->notify(
                    title: "Pago aprobado — Recibo {$receipt->formattedNumber}",
                    body: "Tu pago reportado de \$ {$payment->usdEquivalent->format()} USD fue verificado y aprobado. Ya puedes descargar el recibo {$receipt->formattedNumber}.",
                    actionUrl: "/mis-representados/{$payment->studentId}/pagos",
                    recipients: $guardians,
                    sourceType: 'billing_payment',
                    sourceId: $payment->id,
                );
            }

            return $receipt->id ?? 0;
        });
    }
}
