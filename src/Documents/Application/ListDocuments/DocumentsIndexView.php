<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\ListDocuments;

use AulaX\Documents\Application\DTO\DocumentHistoryPage;

final readonly class DocumentsIndexView
{
    /**
     * @param  list<array{id: int, name: string, status: string}>  $schoolYears
     * @param  list<string>  $missingNotices
     * @param  list<array{value: string, label: string}>  $kinds
     */
    public function __construct(
        public DocumentHistoryPage $page,
        public array $schoolYears,
        public array $missingNotices,
        public array $kinds,
    ) {}
}
