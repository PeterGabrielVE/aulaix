<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\DTO;

/**
 * Minimal public QR verification projection (SPEC-012 DOC-R07.2, R07.3).
 *
 * By construction this DTO never holds full student names, complete IDs,
 * grades, literals, descriptive reports, guardian data, good-conduct
 * observations or internal void reasons.
 */
final readonly class PublicVerificationView
{
    public function __construct(
        public string $status,
        public string $statusLabel,
        public string $institutionName,
        public ?string $institutionDeaCode,
        public string $kind,
        public string $kindLabel,
        public string $periodLabel,
        public string $issuedAt,
        public ?string $expiresAt,
        public ?string $voidedAt,
        public string $studentInitials,
        public string $studentIdLast4,
    ) {}
}
