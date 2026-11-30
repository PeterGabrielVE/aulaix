<?php

namespace App\Http\Controllers;

use App\Http\Requests\IssueCertificateRequest;
use App\Http\Requests\IssueFinalReportRequest;
use App\Http\Requests\IssueSectionBatchRequest;
use App\Http\Requests\IssueTermReportRequest;
use App\Http\Requests\VoidDocumentRequest;
use AulaX\Documents\Application\DownloadDocument\DownloadDocumentQuery;
use AulaX\Documents\Application\DTO\DocumentHistoryFilters;
use AulaX\Documents\Application\DTO\DownloadablePdf;
use AulaX\Documents\Application\DTO\IssuedDocumentView;
use AulaX\Documents\Application\IssueCertificate\IssueCertificateCommand;
use AulaX\Documents\Application\IssueCertificate\IssueCertificateHandler;
use AulaX\Documents\Application\IssueFinalReport\IssueFinalReportCommand;
use AulaX\Documents\Application\IssueFinalReport\IssueFinalReportHandler;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchCommand;
use AulaX\Documents\Application\IssueSectionBatch\IssueSectionBatchHandler;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportCommand;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportHandler;
use AulaX\Documents\Application\ListDocuments\ListDocumentsQuery;
use AulaX\Documents\Application\VoidDocument\VoidDocumentCommand;
use AulaX\Documents\Application\VoidDocument\VoidDocumentHandler;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Authenticated institution document management (SPEC-012 DOC-R01 – R06, R08).
 * Every PDF download returns a non-streamed Response (ADR 0011) with private
 * no-store caching and nosniff protection.
 */
class DocumentController extends Controller
{
    public function index(Request $request, ListDocumentsQuery $list): InertiaResponse
    {
        $kind = $request->query('tipo');
        $schoolYearId = $request->query('anio');
        $status = $request->query('estado');
        $search = $request->query('buscar');
        $page = max(1, (int) $request->query('pagina', 1));

        $view = $list(new DocumentHistoryFilters(
            kind: is_string($kind) && $kind !== '' ? $kind : null,
            schoolYearId: is_numeric($schoolYearId) ? (int) $schoolYearId : null,
            status: is_string($status) && $status !== '' ? $status : null,
            search: is_string($search) && $search !== '' ? $search : null,
            page: $page,
        ));

        return Inertia::render('Documents/Index', [
            'documents' => array_map(self::presentDocument(...), $view->page->items),
            'pagination' => [
                'page' => $view->page->page,
                'lastPage' => $view->page->lastPage,
                'total' => $view->page->total,
            ],
            'filters' => [
                'kind' => is_string($kind) ? $kind : '',
                'schoolYearId' => is_numeric($schoolYearId) ? (int) $schoolYearId : '',
                'status' => is_string($status) ? $status : '',
                'search' => is_string($search) ? $search : '',
            ],
            'schoolYears' => $view->schoolYears,
            'kinds' => $view->kinds,
            'missingNotices' => $view->missingNotices,
        ]);
    }

    public function issueTermReport(IssueTermReportRequest $request, int $student, IssueTermReportHandler $handler): Response
    {
        $pdf = $handler(new IssueTermReportCommand(
            studentId: $student,
            schoolYearId: $request->integer('school_year_id'),
            sectionId: $request->integer('section_id'),
            term: $request->integer('term'),
        ));

        return self::pdfResponse($pdf);
    }

    public function issueFinalReport(IssueFinalReportRequest $request, int $student, IssueFinalReportHandler $handler): Response
    {
        $pdf = $handler(new IssueFinalReportCommand(
            studentId: $student,
            schoolYearId: $request->integer('school_year_id'),
            sectionId: $request->integer('section_id'),
        ));

        return self::pdfResponse($pdf);
    }

    public function issueSectionBatch(IssueSectionBatchRequest $request, int $section, IssueSectionBatchHandler $handler): Response
    {
        $term = $request->validated('term');
        $pdf = $handler(new IssueSectionBatchCommand(
            schoolYearId: $request->integer('school_year_id'),
            sectionId: $section,
            term: $term === null ? null : (int) $term,
        ));

        return self::pdfResponse($pdf);
    }

    public function issueCertificate(IssueCertificateRequest $request, int $student, IssueCertificateHandler $handler): Response
    {
        $kind = DocumentKind::tryFrom((string) $request->validated('kind'))
            ?? throw BusinessRuleViolation::onField('kind', 'El tipo de constancia no es válido.');

        $year = $request->validated('school_year_id');
        $days = $request->validated('validity_days');

        $pdf = $handler(new IssueCertificateCommand(
            studentId: $student,
            kind: $kind,
            schoolYearId: $year === null ? null : (int) $year,
            validityDays: $days === null ? null : (int) $days,
            goodConductNote: $request->validated('observation'),
            graduationOnly: $request->boolean('graduation_only'),
        ));

        return self::pdfResponse($pdf);
    }

    public function download(int $document, DownloadDocumentQuery $download): Response
    {
        return self::pdfResponse($download($document));
    }

    public function void(VoidDocumentRequest $request, int $document, VoidDocumentHandler $handler): RedirectResponse
    {
        $handler(new VoidDocumentCommand($document, (string) $request->validated('reason')));

        return back()->with('success', 'El documento quedó anulado.');
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentDocument(IssuedDocumentView $doc): array
    {
        return [
            'id' => $doc->id,
            'studentId' => $doc->studentId,
            'studentFullName' => $doc->studentFullName,
            'gradeCode' => $doc->gradeCode,
            'kind' => $doc->kind,
            'kindLabel' => $doc->kindLabel,
            'schoolYearId' => $doc->schoolYearId,
            'term' => $doc->term,
            'periodLabel' => $doc->periodLabel,
            'codeHint' => $doc->codeHint,
            'status' => $doc->status,
            'statusLabel' => $doc->statusLabel,
            'downloadable' => $doc->downloadable,
            'issuedAt' => $doc->issuedAt,
            'issuedByName' => $doc->issuedByName,
            'expiresAt' => $doc->expiresAt,
            'voidedAt' => $doc->voidedAt,
            'voidedByName' => $doc->voidedByName,
            'voidReason' => $doc->voidReason,
        ];
    }

    private static function pdfResponse(DownloadablePdf $pdf): Response
    {
        return response($pdf->bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
