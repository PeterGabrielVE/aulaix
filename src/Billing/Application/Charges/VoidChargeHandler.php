<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Charges;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Audit\Application\FieldChange;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;
use AulaX\Shared\Domain\NotFound;

final readonly class VoidChargeHandler
{
    public function __construct(
        private BillingAccess $access,
        private ChargeRepository $charges,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(VoidChargeCommand $command): void
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $this->transactions->run(function () use ($command): void {
            $locked = $this->charges->lockByIds([$command->chargeId]);
            $charge = $locked[$command->chargeId] ?? throw new NotFound('Cargo no encontrado.');

            $voided = $charge->void($command->actorId, $command->reason, $this->clock->now());
            $this->charges->save($voided);

            $this->audit->record(AuditEvent::of(
                'billing.charge.voided',
                AuditSubject::of('billing_charge', $charge->id ?? 0),
                [
                    FieldChange::of('status', $charge->status->value, $voided->status->value),
                    FieldChange::of('reason', null, $voided->voidReason),
                ],
            ));
        });
    }
}
