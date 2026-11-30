<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordAttendanceSessionRequest;
use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionCommand;
use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionHandler;
use AulaX\Attendance\Application\Sheet\LoadAttendanceSheetQuery;
use AulaX\Attendance\Application\Sheet\SheetRowView;
use AulaX\Attendance\Application\Summary\AttendanceRecordDetailView;
use AulaX\Attendance\Application\Summary\ListAttendanceAlertsQuery;
use AulaX\Attendance\Application\Summary\ShowStudentAttendanceQuery;
use AulaX\Attendance\Application\Summary\StudentRiskRowView;
use AulaX\Attendance\Application\Summary\SubjectAttendanceSummaryView;
use AulaX\Attendance\Application\Summary\TermAttendanceSummaryView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HTTP entry adapter for SPEC-018 Attendance roll call, risk alerts board and
 * student attendance history (constitution A-05, S-10).
 */
class AttendanceController extends Controller
{
    public function index(Request $request, ListAttendanceAlertsQuery $alerts): Response
    {
        $schoolYearId = $request->filled('school_year_id') ? $request->integer('school_year_id') : null;
        $term = $request->filled('term') ? $request->integer('term') : null;
        $grade = $request->filled('grade') ? (string) $request->string('grade') : null;
        $sectionId = $request->filled('section_id') ? $request->integer('section_id') : null;
        $onlyAtRisk = $request->boolean('only_at_risk');

        $board = $alerts($schoolYearId, $term, $grade, $sectionId, $onlyAtRisk);

        return Inertia::render('Attendance/Index', [
            'board' => [
                'schoolYearId' => $board->schoolYearId,
                'schoolYearName' => $board->schoolYearName,
                'schoolYearStatus' => $board->schoolYearStatus,
                'selectedTerm' => $board->selectedTerm,
                'selectedGrade' => $board->selectedGrade,
                'selectedSectionId' => $board->selectedSectionId,
                'onlyAtRisk' => $board->onlyAtRisk,
                'canManage' => $board->canManage,
                'today' => $board->today,
                'schoolYears' => $board->schoolYears,
                'accessibleSections' => $board->accessibleSections,
                'totalStudents' => $board->totalStudents,
                'atRiskCount' => $board->atRiskCount,
                'rows' => array_map(self::presentRiskRow(...), $board->rows),
            ],
        ]);
    }

    public function sheet(Request $request, LoadAttendanceSheetQuery $loadSheet): Response
    {
        $data = $request->validate([
            'school_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $view = $loadSheet(
            schoolYearId: (int) $data['school_year_id'],
            sectionId: (int) $data['section_id'],
            occurredOn: (string) $data['occurred_on'],
            subjectId: isset($data['subject_id']) ? (int) $data['subject_id'] : null,
        );

        return Inertia::render('Attendance/Sheet', [
            'sheet' => [
                'schoolYearId' => $view->schoolYearId,
                'schoolYearName' => $view->schoolYearName,
                'schoolYearStatus' => $view->schoolYearStatus,
                'sectionId' => $view->sectionId,
                'gradeCode' => $view->gradeCode,
                'gradeName' => $view->gradeName,
                'level' => $view->level,
                'sectionLetter' => $view->sectionLetter,
                'mode' => $view->mode,
                'subjectId' => $view->subjectId,
                'subjectName' => $view->subjectName,
                'occurredOn' => $view->occurredOn,
                'term' => $view->term,
                'termStatus' => $view->termStatus,
                'sessionId' => $view->sessionId,
                'alreadyRecorded' => $view->alreadyRecorded,
                'canEdit' => $view->canEdit,
                'requiresCorrectionReason' => $view->requiresCorrectionReason,
                'closedTermCorrectionReason' => $view->closedTermCorrectionReason,
                'readOnlyMessage' => $view->readOnlyMessage,
                'rows' => array_map(fn (SheetRowView $row) => [
                    'studentId' => $row->studentId,
                    'fullName' => $row->fullName,
                    'identification' => $row->identification,
                    'status' => $row->status,
                    'note' => $row->note,
                    'recordId' => $row->recordId,
                    'previouslyRecorded' => $row->previouslyRecorded,
                ], $view->rows),
            ],
        ]);
    }

    public function record(RecordAttendanceSessionRequest $request, RecordAttendanceSessionHandler $recordSession): RedirectResponse
    {
        $entries = array_map(
            fn (array $row) => [
                'studentId' => (int) $row['student_id'],
                'status' => (string) $row['status'],
                'note' => isset($row['note']) ? (string) $row['note'] : null,
            ],
            $request->validated('entries'),
        );

        $result = $recordSession(new RecordAttendanceSessionCommand(
            schoolYearId: (int) $request->validated('school_year_id'),
            sectionId: (int) $request->validated('section_id'),
            subjectId: $request->validated('subject_id') !== null ? (int) $request->validated('subject_id') : null,
            occurredOn: (string) $request->validated('occurred_on'),
            entries: $entries,
            correctionReason: $request->validated('correction_reason'),
        ));

        $message = $result->wasClosedTermCorrection
            ? 'Corrección de asistencia en lapso cerrado registrada y auditada.'
            : ($result->wasUpdated ? 'Pase de lista actualizado correctamente.' : 'Pase de lista registrado correctamente.');

        return redirect()->route('attendance.sheet', array_filter([
            'school_year_id' => (int) $request->validated('school_year_id'),
            'section_id' => (int) $request->validated('section_id'),
            'occurred_on' => (string) $request->validated('occurred_on'),
            'subject_id' => $request->validated('subject_id'),
        ], fn ($value) => $value !== null))->with('success', $message);
    }

    public function student(Request $request, int $student, ShowStudentAttendanceQuery $showStudentAttendance): Response
    {
        $schoolYearId = $request->filled('school_year_id') ? $request->integer('school_year_id') : null;
        $term = $request->filled('term') ? $request->integer('term') : null;

        $view = $showStudentAttendance($student, $schoolYearId, $term);

        return Inertia::render('Attendance/Student', [
            'history' => [
                'studentId' => $view->studentId,
                'studentFullName' => $view->studentFullName,
                'studentIdentification' => $view->studentIdentification,
                'schoolYearId' => $view->schoolYearId,
                'schoolYearName' => $view->schoolYearName,
                'schoolYearStatus' => $view->schoolYearStatus,
                'selectedTerm' => $view->selectedTerm,
                'canJustify' => $view->canJustify,
                'availableYears' => $view->availableYears,
                'terms' => array_map(self::presentTerm(...), $view->terms),
                'annual' => self::presentTerm($view->annual),
                'subjects' => array_map(self::presentSubject(...), $view->subjects),
                'records' => array_map(fn (AttendanceRecordDetailView $record) => [
                    'recordId' => $record->recordId,
                    'sessionId' => $record->sessionId,
                    'term' => $record->term,
                    'occurredOn' => $record->occurredOn,
                    'subjectId' => $record->subjectId,
                    'subjectName' => $record->subjectName,
                    'sectionLabel' => $record->sectionLabel,
                    'status' => $record->status,
                    'statusLabel' => $record->statusLabel,
                    'note' => $record->note,
                    'justifiedAt' => $record->justifiedAt,
                    'canJustify' => $record->canJustify,
                ], $view->records),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentTerm(TermAttendanceSummaryView $summary): array
    {
        return [
            'term' => $summary->term,
            'totalSessions' => $summary->totalSessions,
            'present' => $summary->present,
            'late' => $summary->late,
            'unjustifiedAbsences' => $summary->unjustifiedAbsences,
            'justifiedAbsences' => $summary->justifiedAbsences,
            'effectivePercentage' => $summary->effectivePercentage,
            'atRisk' => $summary->atRisk,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function presentSubject(SubjectAttendanceSummaryView $subject): array
    {
        return [
            'subjectId' => $subject->subjectId,
            'subjectName' => $subject->subjectName,
            'totalSessions' => $subject->totalSessions,
            'present' => $subject->present,
            'late' => $subject->late,
            'unjustifiedAbsences' => $subject->unjustifiedAbsences,
            'justifiedAbsences' => $subject->justifiedAbsences,
            'effectivePercentage' => $subject->effectivePercentage,
            'atRisk' => $subject->atRisk,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function presentRiskRow(StudentRiskRowView $row): array
    {
        return [
            'studentId' => $row->studentId,
            'fullName' => $row->fullName,
            'identification' => $row->identification,
            'sectionId' => $row->sectionId,
            'gradeCode' => $row->gradeCode,
            'gradeName' => $row->gradeName,
            'level' => $row->level,
            'sectionLetter' => $row->sectionLetter,
            'totalSessions' => $row->totalSessions,
            'present' => $row->present,
            'late' => $row->late,
            'unjustifiedAbsences' => $row->unjustifiedAbsences,
            'justifiedAbsences' => $row->justifiedAbsences,
            'effectivePercentage' => $row->effectivePercentage,
            'atRisk' => $row->atRisk,
            'atRiskSubjects' => array_map(self::presentSubject(...), $row->atRiskSubjects),
        ];
    }
}
