<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\FeeConcept;

interface FeeConceptRepository
{
    public function findById(int $conceptId): ?FeeConcept;

    public function existsByNameInYear(int $schoolYearId, string $name, ?int $ignoreId = null): bool;

    /**
     * @return list<FeeConcept>
     */
    public function forSchoolYear(int $schoolYearId): array;

    public function save(FeeConcept $concept): int;
}

