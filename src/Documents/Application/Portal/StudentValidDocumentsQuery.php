<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\Portal;

use AulaX\Documents\Application\Port\DocumentHistoryDirectory;
use AulaX\Documents\Domain\DocumentStatus;
use AulaX\Shared\Domain\Clock;

/**
 * Public Application read query for SPEC-020 GuardianPortal (A-06, POR-R04.1,
 * POR-R04.2, POR-R06.1): exposes ONLY valid (non-voided, non-expired) documents
 * already issued by the institution for a student. Caller enforces guardian link.
 */
final readonly class StudentValidDocumentsQuery
{
    public function __construct(
        private DocumentHistoryDirectory $history,
        private Clock $clock,
    ) {}

    /**
     * @return list<ValidStudentDocumentView>
     */
    public function forStudent(int $studentId, ?int $schoolYearId = null): array
    {
        $now = $this->clock->now();
        $rows = $this->history->forStudent($studentId, allowedGrades: null, now: $now);
        $valid = [];

        foreach ($rows as $row) {
            if ($row->status !== DocumentStatus::Valid->value) {
                continue;
            }

            if ($schoolYearId !== null && $row->schoolYearId !== null && $row->schoolYearId !== $schoolYearId) {
                continue;
            }

            $valid[] = new ValidStudentDocumentView(
                id: $row->id,
                kind: $row->kind,
                kindLabel: $row->kindLabel,
                schoolYearId: $row->schoolYearId,
                term: $row->term,
                periodLabel: $row->periodLabel,
                issuedAt: $row->issuedAt,
                expiresAt: $row->expiresAt,
            );
        }

        return $valid;
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, int> studentId => validCount
     */
    public function validCountsForStudents(array $studentIds, ?int $schoolYearId = null): array
    {
        return $this->history->validCountsForStudents($studentIds, $schoolYearId, $this->clock->now());
    }
}
