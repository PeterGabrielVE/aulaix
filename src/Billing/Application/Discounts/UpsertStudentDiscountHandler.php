<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Discounts;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Audit\Application\FieldChange;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Application\Port\StudentDiscountRepository;
use AulaX\Billing\Domain\DiscountType;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\StudentDiscount;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\NotFound;

final readonly class UpsertStudentDiscountHandler
{
    public function __construct(
        private BillingAccess $access,
        private BillingSchoolContextPort $school,
        private FeeConceptRepository $concepts,
        private StudentDiscountRepository $discounts,
        private AuditTrail $audit,
        private TransactionManager $transactions,
    ) {}

    public function __invoke(UpsertStudentDiscountCommand $command): int
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        if ($this->school->studentSummary($command->studentId, $command->schoolYearId) === null) {
            throw new NotFound('Estudiante no encontrado.');
        }

        if ($command->conceptId !== null) {
            $concept = $this->concepts->findById($command->conceptId);

            if ($concept === null || $concept->schoolYearId !== $command->schoolYearId) {
                throw new NotFound('Concepto de cobro no encontrado para el año escolar indicado.');
            }
        }

        $type = DiscountType::fromInput($command->discountType);

        if ($type === DiscountType::Percentage) {
            if (! preg_match('/^\d+$/', trim($command->valueInput))) {
                throw BusinessRuleViolation::onField('value', 'El porcentaje de beca debe ser un entero entre 1 y 100.');
            }

            $value = (int) trim($command->valueInput);
        } else {
            $value = MoneyUsd::fromDecimalString($command->valueInput, 'value')->cents;
        }

        $discount = new StudentDiscount(
            id: null,
            schoolYearId: $command->schoolYearId,
            studentId: $command->studentId,
            conceptId: $command->conceptId,
            discountType: $type,
            value: $value,
            reason: trim($command->reason),
            active: true,
            createdBy: $command->actorId,
        );

        return $this->transactions->run(function () use ($discount): int {
            $id = $this->discounts->save($discount);

            $this->audit->record(AuditEvent::of(
                'billing.discount.created',
                AuditSubject::of('billing_discount', $id),
                [
                    FieldChange::of('student_id', null, $discount->studentId),
                    FieldChange::of('discount_type', null, $discount->discountType->value),
                    FieldChange::of('value', null, $discount->value),
                    FieldChange::of('reason', null, $discount->reason),
                ],
            ));

            return $id;
        });
    }
}
