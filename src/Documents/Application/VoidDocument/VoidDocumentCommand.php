<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\VoidDocument;

final readonly class VoidDocumentCommand
{
    public function __construct(
        public int $documentId,
        public string $reason,
    ) {}
}
