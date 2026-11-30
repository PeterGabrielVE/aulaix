<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Justify;

final readonly class JustifyAbsenceRangeCommand
{
    public function __construct(
        public int $studentId,
        public int $schoolYearId,
        public string $from,
        public string $to,
        public string $reason,
    ) {}
}
