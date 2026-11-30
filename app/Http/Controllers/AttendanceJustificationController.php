<?php

namespace App\Http\Controllers;

use App\Http\Requests\JustifyAttendanceRangeRequest;
use App\Http\Requests\JustifyAttendanceRecordRequest;
use AulaX\Attendance\Application\Justify\JustifyAbsenceCommand;
use AulaX\Attendance\Application\Justify\JustifyAbsenceHandler;
use AulaX\Attendance\Application\Justify\JustifyAbsenceRangeCommand;
use AulaX\Attendance\Application\Justify\JustifyAbsenceRangeHandler;
use Illuminate\Http\RedirectResponse;

/**
 * HTTP entry adapter for post-hoc attendance justifications (individual and
 * date-range; SPEC-018 ASI-R03, R04, R09, constitution A-05).
 */
class AttendanceJustificationController extends Controller
{
    public function justifyRecord(
        JustifyAttendanceRecordRequest $request,
        int $record,
        JustifyAbsenceHandler $justify,
    ): RedirectResponse {
        $justify(new JustifyAbsenceCommand(
            recordId: $record,
            reason: (string) $request->validated('reason'),
        ));

        return back()->with('success', 'Inasistencia justificada correctamente.');
    }

    public function justifyRange(
        JustifyAttendanceRangeRequest $request,
        int $student,
        JustifyAbsenceRangeHandler $justifyRange,
    ): RedirectResponse {
        $result = $justifyRange(new JustifyAbsenceRangeCommand(
            studentId: $student,
            schoolYearId: (int) $request->validated('school_year_id'),
            from: (string) $request->validated('from'),
            to: (string) $request->validated('to'),
            reason: (string) $request->validated('reason'),
        ));

        $message = $result->updatedCount === 0
            ? 'No había inasistencias injustificadas registradas en ese rango de fechas.'
            : "Se justificaron {$result->updatedCount} inasistencia(s) en el rango indicado.";

        return back()->with('success', $message);
    }
}
