<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentRequest;
use App\Http\Requests\WithdrawalRequest;
use AulaX\Attendance\Application\Summary\ShowStudentAttendanceQuery;
use AulaX\Attendance\Domain\AttendanceNotFound;
use AulaX\Catalogs\Application\Countries;
use AulaX\Catalogs\Application\Geography\GeographyDirectory;
use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\ListDocuments\ListStudentDocumentsQuery;
use AulaX\Enrollment\Application\Roster\HistoryEntry;
use AulaX\Enrollment\Application\Roster\StudentHistoryQuery;
use AulaX\Evaluation\Application\StudentPendings\StudentPendingsQuery;
use AulaX\Evaluation\Application\StudentPendings\StudentPendingView;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Students\Application\ChangeHealth\ChangeHealthCommand;
use AulaX\Students\Application\ChangeHealth\ChangeHealthHandler;
use AulaX\Students\Application\ListStudents\ListStudentsQuery;
use AulaX\Students\Application\ListStudents\StudentListItem;
use AulaX\Students\Application\RegisterStudent\RegisterStudentCommand;
use AulaX\Students\Application\RegisterStudent\RegisterStudentHandler;
use AulaX\Students\Application\ReinstateStudent\ReinstateStudentHandler;
use AulaX\Students\Application\ShowStudent\GuardianLinkView;
use AulaX\Students\Application\ShowStudent\ShowStudentQuery;
use AulaX\Students\Application\ShowStudent\StudentView;
use AulaX\Students\Application\ShowStudent\WithdrawalView;
use AulaX\Students\Application\UpdateStudent\UpdateStudentCommand;
use AulaX\Students\Application\UpdateStudent\UpdateStudentHandler;
use AulaX\Students\Application\WithdrawStudent\WithdrawStudentCommand;
use AulaX\Students\Application\WithdrawStudent\WithdrawStudentHandler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The students of the open institution (SPEC-009): list, record and form.
 * Seeing them needs ver-estudiantes and changing them gestionar-estudiantes
 * (route middleware, and again in the use cases); every rule lives in the
 * use cases.
 */
class StudentController extends Controller
{
    public function index(Request $request, ListStudentsQuery $listStudents): Response
    {
        $search = (string) $request->query('buscar', '');
        $withdrawn = $request->boolean('retirados');
        $page = $listStudents($search, $withdrawn, max(1, (int) $request->query('pagina', 1)));

        return Inertia::render('Students/Index', [
            'students' => array_map(fn (StudentListItem $student) => [
                'id' => $student->id,
                'fullName' => $student->fullName,
                'identificationType' => $student->identificationType,
                'identification' => $student->identification,
                'status' => $student->status,
            ], $page->items),
            'filters' => ['search' => $search, 'withdrawn' => $withdrawn],
            'pagination' => ['page' => $page->page, 'lastPage' => $page->lastPage(), 'total' => $page->total],
            'canManage' => $this->canManage($request),
        ]);
    }

    public function show(
        Request $request,
        int $student,
        ShowStudentQuery $showStudent,
        StudentHistoryQuery $history,
        StudentPendingsQuery $pendings,
        ListStudentDocumentsQuery $studentDocuments,
        ShowStudentAttendanceQuery $studentAttendance,
    ): Response {
        // Seeing the record is checked here first: the pending subjects come after it (RVP-R06.2).
        $record = self::present($showStudent($student, includeHealth: true));
        $canIssueDocuments = (bool) $request->user()?->can('emitir-documentos');
        $documentsPanel = null;

        if ($canIssueDocuments) {
            try {
                $docView = $studentDocuments($student);
                $documentsPanel = [
                    'documents' => array_map(DocumentController::presentDocument(...), $docView->documents),
                    'missingNotices' => $docView->missingNotices,
                    'enrollments' => $docView->enrollments,
                    'hasWithdrawal' => $docView->hasWithdrawal,
                ];
            } catch (DocumentNotFound) {
                $documentsPanel = null;
            }
        }

        $canViewAttendance = (bool) $request->user()?->can('registrar-asistencia')
            || (bool) $request->user()?->can('gestionar-asistencia');
        $attendancePanel = null;

        if ($canViewAttendance) {
            try {
                $attView = $studentAttendance($student);
                $attendancePanel = [
                    'schoolYearId' => $attView->schoolYearId,
                    'schoolYearName' => $attView->schoolYearName,
                    'annual' => AttendanceController::presentTerm($attView->annual),
                    'terms' => array_map(AttendanceController::presentTerm(...), $attView->terms),
                ];
            } catch (AuthorizationDenied|AttendanceNotFound) {
                $attendancePanel = null;
            }
        }

        return Inertia::render('Students/Show', [
            'student' => $record,
            'canManage' => $this->canManage($request),
            'canIssueDocuments' => $canIssueDocuments && $documentsPanel !== null,
            'documentsPanel' => $documentsPanel,
            'attendancePanel' => $attendancePanel,
            // SPEC-010 MAT-R04.6, R14.6.
            'enrollments' => array_map(fn (HistoryEntry $entry) => [
                'enrollmentId' => $entry->enrollmentId,
                'gradeName' => $entry->gradeName,
                'letter' => $entry->letter,
                'startsOn' => $entry->startsOn,
                'endsOn' => $entry->endsOn,
                'endReason' => $entry->endReason,
                'endNote' => $entry->endNote,
                'annulmentReason' => $entry->annulmentReason,
                'annulmentNote' => $entry->annulmentNote,
                'annulledAt' => $entry->annulledAt,
                'current' => $entry->current,
            ], $history($student)),
            // SPEC-016 RVP-R06.1.
            'pendings' => array_map(fn (StudentPendingView $pending) => [
                'subjectId' => $pending->subjectId,
                'subject' => $pending->subject,
                'originGrade' => $pending->originGrade,
                'originSchoolYear' => $pending->originSchoolYear,
                'standing' => $pending->standing,
                'score' => $pending->score,
                'decidedIn' => $pending->decidedIn,
            ], $pendings($student)),
        ]);
    }

    public function create(Countries $countries, GeographyDirectory $geography): Response
    {
        return Inertia::render('Students/Form', [
            'student' => null,
            'options' => self::options($countries, $geography, null),
        ]);
    }

    public function edit(int $student, ShowStudentQuery $showStudent, Countries $countries, GeographyDirectory $geography): Response
    {
        $view = $showStudent($student, includeHealth: true);

        return Inertia::render('Students/Form', [
            'student' => self::present($view),
            'options' => self::options($countries, $geography, $view->parishId),
        ]);
    }

    public function store(StudentRequest $request, RegisterStudentHandler $registerStudent): RedirectResponse
    {
        $id = $registerStudent(new RegisterStudentCommand(
            $request->fields(),
            $request->validated('allergies'),
            $request->validated('medical_conditions'),
            $request->validated('disability'),
        ));

        return redirect()->route('students.show', $id->value)->with('success', 'Se registró el estudiante.');
    }

    public function update(StudentRequest $request, int $student, UpdateStudentHandler $updateStudent): RedirectResponse
    {
        $updateStudent(new UpdateStudentCommand($student, $request->fields()));

        return redirect()->route('students.show', $student)->with('success', 'Se guardaron los datos del estudiante.');
    }

    public function health(Request $request, int $student, ChangeHealthHandler $changeHealth): RedirectResponse
    {
        $data = $request->validate([
            'allergies' => ['nullable', 'string', 'max:1000'],
            'medical_conditions' => ['nullable', 'string', 'max:1000'],
            'disability' => ['nullable', 'string', 'max:1000'],
        ]);

        $changeHealth(new ChangeHealthCommand($student, $data['allergies'] ?? null, $data['medical_conditions'] ?? null, $data['disability'] ?? null));

        return back()->with('success', 'Se guardaron los datos de salud.');
    }

    public function withdraw(WithdrawalRequest $request, int $student, WithdrawStudentHandler $withdrawStudent): RedirectResponse
    {
        $withdrawStudent(new WithdrawStudentCommand(
            $student,
            $request->validated('withdrawn_on'),
            $request->validated('reason'),
            $request->validated('note'),
        ));

        return back()->with('success', 'Se registró el retiro.');
    }

    public function reinstate(int $student, ReinstateStudentHandler $reinstateStudent): RedirectResponse
    {
        $reinstateStudent($student);

        return back()->with('success', 'El estudiante está activo de nuevo.');
    }

    private function canManage(Request $request): bool
    {
        return (bool) $request->user()?->can('gestionar-estudiantes');
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(StudentView $student): array
    {
        return [
            'id' => $student->id,
            'givenNames' => $student->givenNames,
            'familyNames' => $student->familyNames,
            'sex' => $student->sex,
            'birthDate' => $student->birthDate,
            'nationality' => $student->nationality,
            'identificationType' => $student->identificationType,
            'identification' => $student->identification,
            'previousSchoolIds' => $student->previousSchoolIds,
            'birthCountry' => $student->birthCountry,
            'birthStateId' => $student->birthStateId,
            'parishId' => $student->parishId,
            'address' => $student->address,
            'emergencyPhone' => $student->emergencyPhone,
            'status' => $student->status,
            'guardians' => array_map(fn (GuardianLinkView $guardian) => [
                'guardianId' => $guardian->guardianId,
                'givenNames' => $guardian->givenNames,
                'familyNames' => $guardian->familyNames,
                'documentType' => $guardian->documentType,
                'document' => $guardian->document,
                'phone' => $guardian->phone,
                'email' => $guardian->email,
                'address' => $guardian->address,
                'relationship' => $guardian->relationship,
                'isLegal' => $guardian->isLegal,
                'isPrimary' => $guardian->isPrimary,
                'hasAccount' => $guardian->hasAccount,
            ], $student->guardians),
            'withdrawals' => array_map(fn (WithdrawalView $withdrawal) => [
                'withdrawnOn' => $withdrawal->withdrawnOn,
                'reason' => $withdrawal->reason,
                'note' => $withdrawal->note,
                'reinstatedOn' => $withdrawal->reinstatedOn,
            ], $student->withdrawals),
            'health' => $student->health === null ? null : [
                'allergies' => $student->health->allergies,
                'medicalConditions' => $student->health->medicalConditions,
                'disability' => $student->health->disability,
            ],
            'hasHealthInfo' => $student->hasHealthInfo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function options(Countries $countries, GeographyDirectory $geography, ?int $parishId): array
    {
        $location = $parishId === null ? null : $geography->locationOf($parishId);

        return [
            'countries' => $countries->all(),
            'states' => $geography->states(),
            'location' => $location,
            'municipalities' => $location === null ? [] : $geography->municipalitiesOf($location['state_id']),
            'parishes' => $location === null ? [] : $geography->parishesOf($location['municipality_id']),
        ];
    }
}
