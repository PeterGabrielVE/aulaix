<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

/**
 * Extension point (ADR 0012, SPEC-019 NOT-R03.2): lets downstream modules
 * react after an attendance session is recorded without Attendance depending
 * on them (A-06).
 */
interface AttendanceRecordedHook
{
    public const string TAG = 'attendance.recorded_hook';

    /**
     * @param  list<int>  $studentIds
     */
    public function onSessionRecorded(
        int $schoolYearId,
        int $term,
        int $sectionId,
        string $gradeCode,
        array $studentIds,
    ): void;
}
