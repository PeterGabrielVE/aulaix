<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Concepts;

use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Domain\FeeConceptType;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\NotFound;

final readonly class UpdateFeeConceptHandler
{
    public function __construct(
        private BillingAccess $access,
        private FeeConceptRepository $concepts,
    ) {}

    public function __invoke(UpdateFeeConceptCommand $command): void
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $existing = $this->concepts->findById($command->conceptId)
            ?? throw new NotFound('Concepto de cobro no encontrado.');

        $edited = $existing->edit(
            name: $command->name,
            type: FeeConceptType::fromInput($command->type),
            amountUsd: MoneyUsd::fromDecimalString($command->amountUsdDecimal, 'amount_usd'),
            scopeType: $command->scopeType,
            scopeValues: $command->scopeValues,
            dueDay: $command->dueDay,
        );

        if ($this->concepts->existsByNameInYear($existing->schoolYearId, $edited->name, $existing->id)) {
            throw BusinessRuleViolation::onField('name', 'Ya existe otro concepto con ese nombre en este año escolar.');
        }

        $this->concepts->save($edited);
    }
}

