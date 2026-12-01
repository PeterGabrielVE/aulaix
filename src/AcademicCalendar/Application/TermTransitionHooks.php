<?php

declare(strict_types=1);

namespace AulaX\AcademicCalendar\Application;

use AulaX\AcademicCalendar\Application\Port\TermTransitionHook;

final readonly class TermTransitionHooks
{
    /**
     * @param  iterable<TermTransitionHook>  $hooks
     */
    public function __construct(private iterable $hooks = []) {}

    /**
     * @param  'closed'|'reopened'  $action
     */
    public function notify(int $schoolYearId, string $schoolYearName, int $term, string $action): void
    {
        foreach ($this->hooks as $hook) {
            $hook->onTermTransition($schoolYearId, $schoolYearName, $term, $action);
        }
    }
}
