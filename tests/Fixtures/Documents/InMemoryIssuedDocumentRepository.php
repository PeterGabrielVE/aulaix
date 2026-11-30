<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use Throwable;

final class InMemoryIssuedDocumentRepository implements IssuedDocumentRepository
{
    /** @var array<int, IssuedDocument> */
    public array $documents = [];

    public ?Throwable $failOnSave = null;

    private int $nextId = 1;

    public function save(IssuedDocument $document): DocumentId
    {
        if ($this->failOnSave !== null) {
            throw $this->failOnSave;
        }

        $id = $document->id ?? DocumentId::fromInt($this->nextId++);

        $stored = IssuedDocument::reconstitute(
            id: $id,
            studentId: $document->studentId,
            schoolYearId: $document->schoolYearId,
            sectionId: $document->sectionId,
            gradeCode: $document->gradeCode,
            kind: $document->kind,
            term: $document->term,
            verificationCodeHash: $document->verificationCodeHash,
            codeHint: $document->codeHint,
            pdfPath: $document->pdfPath,
            pdfSha256: $document->pdfSha256,
            pdfBytes: $document->pdfBytes,
            studentFullNameSnapshot: $document->studentFullNameSnapshot,
            publicSummary: $document->publicSummary,
            institutionNameSnapshot: $document->institutionNameSnapshot,
            institutionDeaSnapshot: $document->institutionDeaSnapshot,
            periodLabel: $document->periodLabel,
            issuedBy: $document->issuedBy,
            issuedAt: $document->issuedAt,
            expiresAt: $document->expiresAt,
            voidedAt: $document->voidedAt(),
            voidedBy: $document->voidedBy(),
            voidReason: $document->voidReason()?->value,
        );

        $this->documents[$id->value] = $stored;

        return $id;
    }

    public function byId(DocumentId $id): ?IssuedDocument
    {
        return isset($this->documents[$id->value]) ? clone $this->documents[$id->value] : null;
    }

    public function byVerificationCodeHash(string $hash): ?IssuedDocument
    {
        foreach ($this->documents as $document) {
            if ($document->verificationCodeHash === $hash) {
                return clone $document;
            }
        }

        return null;
    }
}
