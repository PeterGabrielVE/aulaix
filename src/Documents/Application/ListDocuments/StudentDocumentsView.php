<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\ListDocuments;

use AulaX\Documents\Application\DTO\IssuedDocumentView;

final readonly class StudentDocumentsView
{
    /**
     * @param  list<IssuedDocumentView>  $documents
     * @param  list<string>  $missingNotices
     * @param  list<array{enrollmentId: int, schoolYearId: int, sectionId: int, gradeCode: string, gradeName: string, level: string, sectionLetter: string, startsOn: string, endsOn: ?string, endReason: ?string, isCurrent: bool, outcome: ?string, outcomeLabel: ?string, waitsToGraduate: bool, graduated: bool}>  $enrollments
     */
    public function __construct(
        public int $studentId,
        public array $documents,
        public array $missingNotices,
        public array $enrollments,
        public bool $hasWithdrawal,
    ) {}
}
