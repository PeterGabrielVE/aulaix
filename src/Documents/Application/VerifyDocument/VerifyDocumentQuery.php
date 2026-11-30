<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\VerifyDocument;

use AulaX\Documents\Application\DTO\PublicVerificationView;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\VerificationCode;
use AulaX\Shared\Domain\Clock;

/**
 * Public, unauthenticated QR verification lookup (SPEC-012 DOC-R07.2 – R07.5).
 * Runs inside the institution's read-only RLS transaction so codes belonging
 * to another institution are indistinguishable from nonexistent ones.
 */
final readonly class VerifyDocumentQuery
{
    public function __construct(
        private IssuedDocumentRepository $documents,
        private Clock $clock,
    ) {}

    public function __invoke(string $rawCode): ?PublicVerificationView
    {
        $hash = VerificationCode::hashRaw($rawCode);

        if ($hash === null) {
            return null;
        }

        $document = $this->documents->byVerificationCodeHash($hash);

        if ($document === null) {
            return null;
        }

        $status = $document->statusAt($this->clock->now());

        return new PublicVerificationView(
            status: $status->value,
            statusLabel: $status->label(),
            institutionName: $document->institutionNameSnapshot,
            institutionDeaCode: $document->institutionDeaSnapshot,
            kind: $document->kind->value,
            kindLabel: $document->kind->label(),
            periodLabel: $document->periodLabel,
            issuedAt: $document->issuedAt->format('d/m/Y H:i'),
            expiresAt: $document->expiresAt?->format('d/m/Y'),
            voidedAt: $document->voidedAt()?->format('d/m/Y H:i'),
            studentInitials: $document->publicSummary->initials,
            studentIdLast4: $document->publicSummary->idLast4,
        );
    }
}
