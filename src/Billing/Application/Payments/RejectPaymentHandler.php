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
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;
use AulaX\Shared\Domain\NotFound;

final readonly class RejectPaymentHandler
{
    public function __construct(
        private BillingAccess $access,
        private PaymentRepository $payments,
        private BillingSchoolContextPort $school,
        private BillingNotifierPort $notifier,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(RejectPaymentCommand $command): void
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $this->transactions->run(function () use ($command): void {
            $payment = $this->payments->lockById($command->paymentId)
                ?? throw new NotFound('Pago no encontrado.');

            $rejected = $payment->reject($command->actorId, $command->reason, $this->clock->now());
            $this->payments->save($rejected);

            $this->audit->record(AuditEvent::of(
                'billing.payment.rejected',
                AuditSubject::of('billing_payment', $payment->id ?? 0),
                [
                    FieldChange::of('status', $payment->status->value, $rejected->status->value),
                    FieldChange::of('reason', null, $rejected->rejectionReason),
                ],
            ));

            $guardians = $this->school->guardiansOfStudent($payment->studentId);

            if ($guardians !== []) {
                $this->notifier->notify(
                    title: 'Pago reportado rechazado',
                    body: "El pago reportado de \$ {$payment->usdEquivalent->format()} USD fue rechazado. Motivo: {$rejected->rejectionReason}",
                    actionUrl: "/mis-representados/{$payment->studentId}/pagos",
                    recipients: $guardians,
                    sourceType: 'billing_payment',
                    sourceId: $payment->id,
                );
            }
        });
    }
}
