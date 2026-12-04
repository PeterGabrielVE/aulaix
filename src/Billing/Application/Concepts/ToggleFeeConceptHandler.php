<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Concepts;

use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Shared\Domain\NotFound;

final readonly class ToggleFeeConceptHandler
{
    public function __construct(
        private BillingAccess $access,
        private FeeConceptRepository $concepts,
    ) {}

    public function __invoke(ToggleFeeConceptCommand $command): void
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $existing = $this->concepts->findById($command->conceptId)
            ?? throw new NotFound('Concepto de cobro no encontrado.');

        $this->concepts->save($existing->withActive($command->active));
    }
}

