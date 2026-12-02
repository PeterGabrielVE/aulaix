<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\DownloadStudentDocument;

use AulaX\GuardianPortal\Application\Port\GuardianIdentityPort;
use AulaX\GuardianPortal\Application\Port\ValidDocumentsPort;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\NotFound;

/**
 * Verifies the signed-in guardian's link to $studentId before delivering the
 * immutable PDF of a valid (non-voided, non-expired) document
 * (SPEC-020 POR-R04.2 – R04.4, POR-R07.1, R07.2).
 */
final readonly class DownloadStudentDocumentQuery
{
    public function __construct(
        private GuardianIdentityPort $identity,
        private ValidDocumentsPort $documents,
    ) {}

    /**
     * @throws AuthorizationDenied When $accountId does not represent $studentId.
     * @throws NotFound When the document does not exist, belongs to another student, is voided or is expired.
     */
    public function __invoke(int $accountId, int $studentId, int $documentId): PortalPdfDownload
    {
        $this->identity->representedStudentProfile($accountId, $studentId);

        return $this->documents->downloadValidDocument($studentId, $documentId);
    }
}
