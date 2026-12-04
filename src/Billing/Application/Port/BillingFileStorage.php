<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

use AulaX\Billing\Domain\Exception\InvalidReceiptEvidence;

interface BillingFileStorage
{
    public const int MAX_EVIDENCE_BYTES = 5_242_880; // 5 MB

    /**
     * Validates real magic bytes (PNG/JPEG/WEBP/PDF) and <= 5 MB size, then stores
     * privately under the active institution directory.
     *
     * @return array{path: string, mime: string, bytes: int}
     *
     * @throws InvalidReceiptEvidence
     */
    public function storeEvidence(string $rawBytes): array;

    /**
     * Stores an immutable generated receipt PDF privately and returns its path.
     */
    public function storeReceiptPdf(string $pdfBytes): string;

    public function read(string $path): ?string;
}

