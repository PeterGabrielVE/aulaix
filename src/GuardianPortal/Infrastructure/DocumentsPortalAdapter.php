<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Infrastructure;

use AulaX\Documents\Application\Portal\DownloadValidStudentDocumentQuery;
use AulaX\Documents\Application\Portal\StudentValidDocumentsQuery;
use AulaX\Documents\Application\Portal\ValidStudentDocumentView;
use AulaX\GuardianPortal\Application\DownloadStudentDocument\PortalPdfDownload;
use AulaX\GuardianPortal\Application\Port\ValidDocumentsPort;

/**
 * Bridges GuardianPortal to Documents\Application\Portal (ADR 0009, A-06).
 */
final readonly class DocumentsPortalAdapter implements ValidDocumentsPort
{
    public function __construct(
        private StudentValidDocumentsQuery $listValid,
        private DownloadValidStudentDocumentQuery $downloadValid,
    ) {}

    public function validCountsForStudents(array $studentIds, ?int $schoolYearId): array
    {
        return $this->listValid->validCountsForStudents($studentIds, $schoolYearId);
    }

    public function validDocumentsForStudent(int $studentId, ?int $schoolYearId): array
    {
        return array_map(fn (ValidStudentDocumentView $doc) => [
            'id' => $doc->id,
            'kind' => $doc->kind,
            'kindLabel' => $doc->kindLabel,
            'schoolYearId' => $doc->schoolYearId,
            'term' => $doc->term,
            'periodLabel' => $doc->periodLabel,
            'issuedAt' => $doc->issuedAt,
            'expiresAt' => $doc->expiresAt,
        ], $this->listValid->forStudent($studentId, $schoolYearId));
    }

    public function downloadValidDocument(int $studentId, int $documentId): PortalPdfDownload
    {
        $pdf = ($this->downloadValid)($studentId, $documentId);

        return new PortalPdfDownload($pdf->bytes, $pdf->filename);
    }
}
