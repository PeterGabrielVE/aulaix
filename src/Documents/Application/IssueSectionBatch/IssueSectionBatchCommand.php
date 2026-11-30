<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\IssueSectionBatch;

final readonly class IssueSectionBatchCommand
{
    /**
     * @param  ?int  $term  1, 2 or 3 for term reports; null for final reports.
     */
    public function __construct(
        public int $schoolYearId,
        public int $sectionId,
        public ?int $term,
    ) {}
}
