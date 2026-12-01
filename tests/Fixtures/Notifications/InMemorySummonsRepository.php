<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsId;
use AulaX\Notifications\Domain\SummonsRepository;

final class InMemorySummonsRepository implements SummonsRepository
{
    /** @var array<int, Summons> */
    public array $summons = [];

    private int $nextId = 1;

    public function findById(SummonsId $id, bool $forUpdate = false): ?Summons
    {
        return $this->summons[$id->value] ?? null;
    }

    public function save(Summons $summons): SummonsId
    {
        $id = $summons->id()?->value ?? $this->nextId++;
        $this->summons[$id] = Summons::reconstitute(
            id: SummonsId::fromInt($id),
            studentId: $summons->studentId(),
            schoolYearId: $summons->schoolYearId(),
            sectionId: $summons->sectionId(),
            gradeCode: $summons->gradeCode(),
            createdBy: $summons->createdBy(),
            scheduledAt: $summons->scheduledAt(),
            location: $summons->location(),
            reasonCategory: $summons->reasonCategory(),
            detail: $summons->detail(),
            status: $summons->status(),
            rescheduleRequestedAt: $summons->rescheduleRequestedAt(),
            rescheduleRequestNote: $summons->rescheduleRequestNote(),
            rescheduleRequestedBy: $summons->rescheduleRequestedBy(),
            confirmedAt: $summons->confirmedAt(),
            confirmedBy: $summons->confirmedBy(),
            closedAt: $summons->closedAt(),
            closedBy: $summons->closedBy(),
            outcomeNotes: $summons->outcomeNotes(),
            cancelReason: $summons->cancelReason(),
        );

        return SummonsId::fromInt($id);
    }

    public function listFiltered(
        ?string $status = null,
        ?array $gradeCodes = null,
        ?array $sectionIds = null,
        ?array $studentIds = null,
        ?int $createdBy = null,
    ): array {
        $items = array_values(array_filter($this->summons, function (Summons $s) use ($status, $gradeCodes, $sectionIds, $studentIds, $createdBy): bool {
            if ($status !== null && $s->status()->value !== $status) {
                return false;
            }

            if ($gradeCodes !== null && ! in_array($s->gradeCode(), $gradeCodes, true)) {
                return false;
            }

            if ($studentIds !== null && ! in_array($s->studentId(), $studentIds, true)) {
                return false;
            }

            if ($sectionIds !== null || $createdBy !== null) {
                $inSection = $sectionIds !== null && in_array($s->sectionId(), $sectionIds, true);
                $isCreator = $createdBy !== null && $s->createdBy() === $createdBy;

                if (! $inSection && ! $isCreator) {
                    return false;
                }
            }

            return true;
        }));

        usort($items, fn (Summons $a, Summons $b) => [
            $b->scheduledAt()->getTimestamp(),
            (int) $b->id()?->value,
        ] <=> [
            $a->scheduledAt()->getTimestamp(),
            (int) $a->id()?->value,
        ]);

        return $items;
    }
}
