<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application;

use AulaX\Attendance\Application\Port\AttendanceRecordedHook;

final readonly class AttendanceRecordedHooks
{
    /**
     * @param  iterable<AttendanceRecordedHook>  $hooks
     */
    public function __construct(private iterable $hooks = []) {}

    /**
     * @param  list<int>  $studentIds
     */
    public function notify(
        int $schoolYearId,
        int $term,
        int $sectionId,
        string $gradeCode,
        array $studentIds,
    ): void {
        foreach ($this->hooks as $hook) {
            $hook->onSessionRecorded($schoolYearId, $term, $sectionId, $gradeCode, $studentIds);
        }
    }
}
