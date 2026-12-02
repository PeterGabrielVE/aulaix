<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\Portal;

use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\DTO\DownloadablePdf;
use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\Documents\Application\ReportCardBuilder;
use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\DocumentStatus;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Shared\Domain\Clock;

/**
 * Public Application query for SPEC-020 GuardianPortal (A-06, POR-R04.2 – R04.4):
 * returns the immutable PDF of a valid (non-voided, non-expired) document owned
 * by $studentId. Throws DocumentNotFound homogeneously if missing, belonging to
 * another student, voided, or expired (zero existence oracle).
 */
final readonly class DownloadValidStudentDocumentQuery
{
    public function __construct(
        private IssuedDocumentRepository $documents,
        private DocumentStorage $storage,
        private Clock $clock,
    ) {}

    /**
     * @throws DocumentNotFound
     */
    public function __invoke(int $studentId, int $documentId): DownloadablePdf
    {
        $document = $this->documents->byId(DocumentId::fromInt($documentId));

        if ($document === null || $document->studentId !== $studentId) {
            throw DocumentNotFound::create();
        }

        if ($document->statusAt($this->clock->now()) !== DocumentStatus::Valid) {
            throw DocumentNotFound::create();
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
