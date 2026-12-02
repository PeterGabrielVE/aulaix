<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\DTO\DocumentHistoryFilters;
use AulaX\Documents\Application\DTO\DocumentHistoryPage;
use AulaX\Documents\Application\DTO\IssuedDocumentView;
use AulaX\Documents\Application\Port\DocumentHistoryDirectory;
use AulaX\Documents\Domain\IssuedDocument;
use DateTimeImmutable;

final class InMemoryDocumentHistoryDirectory implements DocumentHistoryDirectory
{
    public function __construct(private readonly InMemoryIssuedDocumentRepository $repository) {}

    public function paginate(DocumentHistoryFilters $filters, ?array $allowedGrades, DateTimeImmutable $now): DocumentHistoryPage
    {
        $items = array_values(array_filter(
            $this->repository->documents,
            function (IssuedDocument $doc) use ($filters, $allowedGrades, $now): bool {
                if ($allowedGrades !== null && ! in_array($doc->gradeCode, $allowedGrades, true)) {
                    return false;
                }

                if ($filters->kind !== null && $doc->kind->value !== $filters->kind) {
                    return false;
                }

                if ($filters->schoolYearId !== null && $doc->schoolYearId !== $filters->schoolYearId) {
                    return false;
                }

                if ($filters->status !== null && $doc->statusAt($now)->value !== $filters->status) {
                    return false;
                }

                return true;
            },
        ));

        return new DocumentHistoryPage(
            items: array_map(fn (IssuedDocument $doc) => $this->toView($doc, $now), $items),
            total: count($items),
            page: 1,
            perPage: $filters->perPage,
            lastPage: 1,
        );
    }

    public function forStudent(int $studentId, ?array $allowedGrades, DateTimeImmutable $now): array
    {
        $items = array_values(array_filter(
            $this->repository->documents,
            fn (IssuedDocument $doc) => $doc->studentId === $studentId
                && ($allowedGrades === null || in_array($doc->gradeCode, $allowedGrades, true)),
        ));

        return array_map(fn (IssuedDocument $doc) => $this->toView($doc, $now), $items);
    }

    public function validCountsForStudents(array $studentIds, ?int $schoolYearId, DateTimeImmutable $now): array
    {
        $counts = [];
        $wanted = array_flip($studentIds);

        foreach ($this->repository->documents as $doc) {
            if (! isset($wanted[$doc->studentId])) {
                continue;
            }

            if ($doc->statusAt($now)->value !== 'valid') {
                continue;
            }

            if ($schoolYearId !== null && $doc->schoolYearId !== null && $doc->schoolYearId !== $schoolYearId) {
                continue;
            }

            $counts[$doc->studentId] = ($counts[$doc->studentId] ?? 0) + 1;
        }

        return $counts;
    }

    private function toView(IssuedDocument $doc, DateTimeImmutable $now): IssuedDocumentView
    {
        $status = $doc->statusAt($now);

        return new IssuedDocumentView(
            id: (int) $doc->id?->value,
            studentId: $doc->studentId,
            studentFullName: $doc->studentFullNameSnapshot,
            gradeCode: $doc->gradeCode,
            kind: $doc->kind->value,
            kindLabel: $doc->kind->label(),
            schoolYearId: $doc->schoolYearId,
            term: $doc->term,
            periodLabel: $doc->periodLabel,
            codeHint: $doc->codeHint,
            status: $status->value,
            statusLabel: $status->label(),
            downloadable: $doc->isDownloadable(),
            issuedAt: $doc->issuedAt->format('Y-m-d H:i'),
            issuedByName: "Usuario #{$doc->issuedBy}",
            expiresAt: $doc->expiresAt?->format('Y-m-d'),
            voidedAt: $doc->voidedAt()?->format('Y-m-d H:i'),
            voidedByName: $doc->voidedBy() === null ? null : "Usuario #{$doc->voidedBy()}",
            voidReason: $doc->voidReason()?->value,
        );
    }
}
