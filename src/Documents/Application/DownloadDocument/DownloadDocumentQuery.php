<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\DownloadDocument;

use AulaX\Documents\Application\DocumentAccess;
use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\DTO\DownloadablePdf;
use AulaX\Documents\Application\Port\AcademicFacts;
use AulaX\Documents\Application\Port\DocumentPermissions;
use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\Documents\Application\ReportCardBuilder;
use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Re-downloads the exact immutable PDF of an issued document while it is not
 * voided (SPEC-012 DOC-R05.4, R05.5, R06.3, R08.2, R08.3, R10.1 – R10.3).
 */
final readonly class DownloadDocumentQuery
{
    private DocumentAccess $access;

    public function __construct(
        private IssuedDocumentRepository $documents,
        private DocumentStorage $storage,
        private DocumentPermissions $permissions,
        private AcademicFacts $academic,
    ) {
        $this->access = new DocumentAccess($permissions, $academic);
    }

    /**
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     * @throws DocumentNotFound
     */
    public function __invoke(int $documentId): DownloadablePdf
    {
        $actorId = $this->access->ensureCanIssue();
        $document = $this->documents->byId(DocumentId::fromInt($documentId))
            ?? throw DocumentNotFound::create();

        $this->access->ensureCanAccessGrade($actorId, $document->gradeCode);

        if (! $document->isDownloadable()) {
            throw BusinessRuleViolation::onField('document', 'No se puede descargar un documento anulado.');
        }

        $bytes = $this->storage->read($document->pdfPath);

        if ($bytes === null) {
            throw DocumentNotFound::create();
        }

        return new DownloadablePdf(
            bytes: $bytes,
            filename: ReportCardBuilder::slugFilename($document->kind->filePrefix(), (string) $document->id?->value, $document->issuedAt->format('Ymd')),
            documentId: $document->id?->value,
        );
    }
}
