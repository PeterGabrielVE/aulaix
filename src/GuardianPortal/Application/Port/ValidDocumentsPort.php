<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\Port;

use AulaX\GuardianPortal\Application\DownloadStudentDocument\PortalPdfDownload;
use AulaX\Shared\Domain\NotFound;

/**
 * Read port over Documents\Application\Portal (ADR 0009, A-06, POR-R04).
 */
interface ValidDocumentsPort
{
    /**
     * @param  list<int>  $studentIds
     * @return array<int, int> studentId => validDocumentCount
     */
    public function validCountsForStudents(array $studentIds, ?int $schoolYearId): array;

    /**
     * @return list<array{
     *     id: int,
     *     kind: string,
     *     kindLabel: string,
     *     schoolYearId: ?int,
     *     term: ?int,
     *     periodLabel: string,
     *     issuedAt: string,
     *     expiresAt: ?string
     * }>
     */
    public function validDocumentsForStudent(int $studentId, ?int $schoolYearId): array;

    /**
     * @throws NotFound When missing, belonging to another student, voided or expired.
     */
    public function downloadValidDocument(int $studentId, int $documentId): PortalPdfDownload;
}
