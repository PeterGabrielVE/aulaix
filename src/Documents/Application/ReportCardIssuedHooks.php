<?php

declare(strict_types=1);

namespace AulaX\Documents\Application;

use AulaX\Documents\Application\Port\ReportCardIssuedHook;

final readonly class ReportCardIssuedHooks
{
    /**
     * @param  iterable<ReportCardIssuedHook>  $hooks
     */
    public function __construct(private iterable $hooks = []) {}

    public function notify(int $studentId, int $schoolYearId, ?int $term, string $periodLabel): void
    {
        foreach ($this->hooks as $hook) {
            $hook->onReportCardIssued($studentId, $schoolYearId, $term, $periodLabel);
        }
    }
}
