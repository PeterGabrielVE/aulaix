<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

final readonly class DraftDescriptiveReportCommand
{
    public function __construct(
        public int $accountId,
        public int $schoolYearId,
        public int $sectionId,
        public int $studentId,
        public string $period,
        public ?string $literal = null,
        public string $strengths = '',
        public string $areasToImprove = '',
    ) {}
}
