<?php

namespace App\Http\Controllers;

use AulaX\GuardianPortal\Application\DownloadStudentDocument\DownloadStudentDocumentQuery;
use AulaX\GuardianPortal\Application\ListRepresentedStudents\ListRepresentedStudentsQuery;
use AulaX\GuardianPortal\Application\ListRepresentedStudents\RepresentedStudentCardView;
use AulaX\GuardianPortal\Application\ShowStudentPortal\ShowStudentPortalQuery;
use AulaX\Tenancy\Application\InstitutionSettings\InstitutionSettingsQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * «Mis representados» — Portal del Representante (SPEC-009 EST-R08.2–R08.3,
 * SPEC-020 POR-R01 – R07): read-only composite view of each represented
 * student's academic progress, attendance, valid official documents and
 * summons. Never exposes health data or third-party guardian private contacts.
 */
class GuardianPortalController extends Controller
{
    public function index(Request $request, ListRepresentedStudentsQuery $listStudents): InertiaResponse
    {
        $view = $listStudents((int) $request->user()->id);

        return Inertia::render('MyStudents/Index', [
            'students' => array_map(fn (RepresentedStudentCardView $student) => [
                'id' => $student->id,
                'fullName' => $student->fullName,
                'identification' => $student->identification,
                'status' => $student->status,
                'sectionLabel' => $student->sectionLabel,
                'level' => $student->level,
                'attendanceAtRisk' => $student->attendanceAtRisk,
                'pendingSummonsCount' => $student->pendingSummonsCount,
                'validDocumentsCount' => $student->validDocumentsCount,
            ], $view->students),
            'corrections' => $view->corrections,
            'pendingSummonsTotal' => $view->pendingSummonsTotal,
            'pendingCorrectionsTotal' => $view->pendingCorrectionsTotal,
        ]);
    }

    public function show(
        Request $request,
        int $student,
        ShowStudentPortalQuery $showPortal,
        InstitutionSettingsQuery $institutionSettings,
    ): InertiaResponse {
        $rawYear = $request->query('school_year_id');
        $requestedYearId = is_numeric($rawYear) && (int) $rawYear > 0 ? (int) $rawYear : null;

        $view = $showPortal((int) $request->user()->id, $student, $requestedYearId);
        $billingEnabled = in_array($institutionSettings()->type, ['privada', 'subvencionada'], true);

        return Inertia::render('MyStudents/Show', [
            'student' => $view->student,
            'enrolledYears' => $view->enrolledYears,
            'selectedYearId' => $view->selectedYearId,
            'selectedYearName' => $view->selectedYearName,
            'selectedYearStatus' => $view->selectedYearStatus,
            'placement' => $view->placement,
            'academics' => $view->academics,
            'attendance' => $view->attendance,
            'documents' => array_map(fn (array $doc) => $doc + [
                'downloadUrl' => route('my-students.documents.download', [
                    'student' => $student,
                    'document' => $doc['id'],
                ]),
            ], $view->documents),
            'summons' => $view->summons,
            'summonsUrl' => route('summons.index'),
            'billingUrl' => $billingEnabled ? route('guardian.billing.show', ['student' => $student]) : null,
        ]);
    }

    public function downloadDocument(Request $request, int $student, int $document, DownloadStudentDocumentQuery $download): HttpResponse
    {
        $pdf = $download((int) $request->user()->id, $student, $document);
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '-', $pdf->filename) ?: 'documento.pdf';

        return response($pdf->bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$safeFilename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
