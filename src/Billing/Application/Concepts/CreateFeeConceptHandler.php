<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Concepts;

use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Domain\FeeConcept;
use AulaX\Billing\Domain\FeeConceptType;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Shared\Domain\BusinessRuleViolation;

final readonly class CreateFeeConceptHandler
{
    public function __construct(
        private BillingAccess $access,
        private FeeConceptRepository $concepts,
    ) {}

    public function __invoke(CreateFeeConceptCommand $command): int
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $concept = FeeConcept::create(
            schoolYearId: $command->schoolYearId,
            name: $command->name,
            type: FeeConceptType::fromInput($command->type),
            amountUsd: MoneyUsd::fromDecimalString($command->amountUsdDecimal, 'amount_usd'),
            scopeType: $command->scopeType,
            scopeValues: $command->scopeValues,
            dueDay: $command->dueDay,
        );

        if ($this->concepts->existsByNameInYear($command->schoolYearId, $concept->name)) {
            throw BusinessRuleViolation::onField('name', 'Ya existe un concepto de cobro con ese nombre en este año escolar.');
        }

        return $this->concepts->save($concept);
    }
}

