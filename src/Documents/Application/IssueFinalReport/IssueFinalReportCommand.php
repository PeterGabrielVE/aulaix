<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\IssueFinalReport;

final readonly class IssueFinalReportCommand
{
    public function __construct(
        public int $studentId,
        public int $schoolYearId,
        public int $sectionId,
    ) {}
}
