<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\VoidDocument;

use AulaX\Audit\Application\AuditTrail;
use AulaX\Documents\Application\DocumentAccess;
use AulaX\Documents\Application\DocumentAudit;
use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\Port\AcademicFacts;
use AulaX\Documents\Application\Port\DocumentPermissions;
use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\VoidReason;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;

/**
 * Irreversibly voids an issued document with a mandatory reason, preserving
 * its history and recording the action in the audit log (SPEC-012 DOC-R06.1 –
 * R06.3, R08.2, R08.3, R09.1, R10.3).
 */
final readonly class VoidDocumentHandler
{
    private DocumentAccess $access;

    public function __construct(
        private IssuedDocumentRepository $documents,
        private DocumentPermissions $permissions,
        private AcademicFacts $academic,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {
        $this->access = new DocumentAccess($permissions, $academic);
    }

    /**
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     * @throws DocumentNotFound
     */
    public function __invoke(VoidDocumentCommand $command): void
    {
        $actorId = $this->access->ensureCanIssue();
        $reason = VoidReason::fromString($command->reason);

        $this->transactions->run(function () use ($command, $reason, $actorId) {
            $document = $this->documents->byId(DocumentId::fromInt($command->documentId))
                ?? throw DocumentNotFound::create();

            $this->access->ensureCanAccessGrade($actorId, $document->gradeCode);

            $document->void($reason, $actorId, $this->clock->now());
            $id = $this->documents->save($document);
            $this->audit->record(DocumentAudit::voided($id, $reason));
        });
    }
}
