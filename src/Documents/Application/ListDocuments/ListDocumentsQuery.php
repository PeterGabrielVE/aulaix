<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\ListDocuments;

use AulaX\Documents\Application\DocumentAccess;
use AulaX\Documents\Application\DTO\DocumentHistoryFilters;
use AulaX\Documents\Application\Port\AcademicFacts;
use AulaX\Documents\Application\Port\DocumentHistoryDirectory;
use AulaX\Documents\Application\Port\DocumentPermissions;
use AulaX\Documents\Application\Port\InstitutionFacts;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\Clock;

/**
 * Institution-wide document history list with filters, Coordinator grade scope
 * and missing-institution-assets notices (SPEC-012 DOC-R05.3, R05.5, R08.2,
 * R08.3).
 */
final readonly class ListDocumentsQuery
{
    private DocumentAccess $access;

    public function __construct(
        private DocumentHistoryDirectory $history,
        private InstitutionFacts $institution,
        private AcademicFacts $academic,
        private DocumentPermissions $permissions,
        private Clock $clock,
    ) {
        $this->access = new DocumentAccess($permissions, $academic);
    }

    /**
     * @throws AuthorizationDenied
     */
    public function __invoke(DocumentHistoryFilters $filters): DocumentsIndexView
    {
        $actorId = $this->access->ensureCanIssue();
        $allowedGrades = $this->access->allowedGradesFor($actorId);

        return new DocumentsIndexView(
            page: $this->history->paginate($filters, $allowedGrades, $this->clock->now()),
            schoolYears: $this->academic->schoolYears(),
            missingNotices: $this->institution->missingNotices(),
            kinds: array_map(fn (DocumentKind $kind) => ['value' => $kind->value, 'label' => $kind->label()], DocumentKind::cases()),
        );
    }
}
