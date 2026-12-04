<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Discounts;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Audit\Application\FieldChange;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\StudentDiscountRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\NotFound;

final readonly class RevokeStudentDiscountHandler
{
    public function __construct(
        private BillingAccess $access,
        private StudentDiscountRepository $discounts,
        private AuditTrail $audit,
        private TransactionManager $transactions,
    ) {}

    public function __invoke(RevokeStudentDiscountCommand $command): void
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $existing = $this->discounts->findById($command->discountId)
            ?? throw new NotFound('Beca o descuento no encontrado.');

        if (! $existing->active) {
            return;
        }

        $this->transactions->run(function () use ($existing): void {
            $this->discounts->save($existing->revoke());

            $this->audit->record(AuditEvent::of(
                'billing.discount.revoked',
                AuditSubject::of('billing_discount', $existing->id ?? 0),
                [
                    FieldChange::of('active', true, false),
                    FieldChange::of('student_id', $existing->studentId, $existing->studentId),
                ],
            ));
        });
    }
}
