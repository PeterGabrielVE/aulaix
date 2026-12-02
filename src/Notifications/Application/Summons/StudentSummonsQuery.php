<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Notifications\Domain\SummonsStatus;

/**
 * Public Application read query for SPEC-020 GuardianPortal (A-06, POR-R01.1,
 * POR-R05.1, POR-R06.1, POR-R06.2): reads summons of a specific student and
 * batch pending counts across represented students. Caller enforces guardian link.
 */
final readonly class StudentSummonsQuery
{
    public function __construct(
        private SummonsRepository $summons,
        private AudienceDirectory $audience,
    ) {}

    /**
     * @return list<array{
     *     id: int,
     *     scheduledAt: string,
     *     location: string,
     *     reasonCategory: string,
     *     reasonLabel: string,
     *     detail: string,
     *     status: string,
     *     statusLabel: string,
     *     isFinal: bool,
     *     createdByName: string,
     *     rescheduleRequestNote: ?string,
     *     outcomeNotes: ?string,
     *     cancelReason: ?string
     * }>
     */
    public function forStudent(int $studentId): array
    {
        $items = $this->summons->listFiltered(studentIds: [$studentId]);

        if ($items === []) {
            return [];
        }

        $creatorIds = array_values(array_unique(array_map(fn (Summons $s) => $s->createdBy(), $items)));
        $creators = $this->audience->staffByAccountIds($creatorIds);

        return array_map(fn (Summons $s) => [
            'id' => (int) $s->id()?->value,
            'scheduledAt' => $s->scheduledAt()->format('c'),
            'location' => $s->location(),
            'reasonCategory' => $s->reasonCategory()->value,
            'reasonLabel' => $s->reasonCategory()->label(),
            'detail' => $s->detail(),
            'status' => $s->status()->value,
            'statusLabel' => $s->status()->label(),
            'isFinal' => $s->status()->isFinal(),
            'createdByName' => $creators[$s->createdBy()]['name'] ?? "Usuario #{$s->createdBy()}",
            'rescheduleRequestNote' => $s->rescheduleRequestNote(),
            'outcomeNotes' => $s->outcomeNotes(),
            'cancelReason' => $s->cancelReason(),
        ], $items);
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, int> studentId => pendingCount
     */
    public function pendingCountsForStudents(array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $counts = [];

        foreach ($this->summons->listFiltered(status: SummonsStatus::Pending->value, studentIds: $ids) as $item) {
            $counts[$item->studentId()] = ($counts[$item->studentId()] ?? 0) + 1;
        }

        return $counts;
    }
}
