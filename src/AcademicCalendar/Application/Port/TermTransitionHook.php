<?php

declare(strict_types=1);

namespace AulaX\AcademicCalendar\Application\Port;

/**
 * Extension point (ADR 0012, SPEC-019 NOT-R03.1): lets downstream modules
 * react when a school term is closed or reopened without AcademicCalendar
 * depending on them (A-06).
 */
interface TermTransitionHook
{
    public const string TAG = 'calendar.term_transition_hook';

    /**
     * @param  'closed'|'reopened'  $action
     */
    public function onTermTransition(int $schoolYearId, string $schoolYearName, int $term, string $action): void;
}
