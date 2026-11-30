<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\Port\DocumentStorage;

final class InMemoryDocumentStorage implements DocumentStorage
{
    /** @var array<string, string> */
    public array $files = [];

    private int $sequence = 1;

    public function store(string $pdfBytes): string
    {
        $path = 'institutions/1/documents/'.str_pad((string) $this->sequence++, 40, '0', STR_PAD_LEFT).'.pdf';
        $this->files[$path] = $pdfBytes;

        return $path;
    }

    public function read(string $path): ?string
    {
        return $this->files[$path] ?? null;
    }

    public function delete(string $path): void
    {
        unset($this->files[$path]);
    }
}
