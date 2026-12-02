<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

final readonly class SummarizeSectionRiskCommand
{
    public function __construct(
        public int $accountId,
        public int $schoolYearId,
        public int $sectionId,
        public ?int $term = null,
    ) {}
}
