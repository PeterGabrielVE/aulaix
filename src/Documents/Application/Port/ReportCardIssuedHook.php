<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\Port;

/**
 * Extension point (ADR 0012, SPEC-019 NOT-R03.4): notifies downstream modules
 * when a term or final report card is issued, without exposing PDF bytes or
 * detailed grades (NOT-R02.4) and without Documents depending on Notifications.
 */
interface ReportCardIssuedHook
{
    public const string TAG = 'documents.report_card_issued_hook';

    public function onReportCardIssued(
        int $studentId,
        int $schoolYearId,
        ?int $term,
        string $periodLabel,
    ): void;
}
