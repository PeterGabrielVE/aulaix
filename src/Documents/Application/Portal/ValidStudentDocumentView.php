<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\Portal;

final readonly class ValidStudentDocumentView
{
    public function __construct(
        public int $id,
        public string $kind,
        public string $kindLabel,
        public ?int $schoolYearId,
        public ?int $term,
        public string $periodLabel,
        public string $issuedAt,
        public ?string $expiresAt,
    ) {}
}
