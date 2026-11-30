<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\IssueTermReport;

final readonly class IssueTermReportCommand
{
    public function __construct(
        public int $studentId,
        public int $schoolYearId,
        public int $sectionId,
        public int $term,
    ) {}
}
