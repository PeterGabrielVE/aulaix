<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsReason;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Notifications\Domain\SummonsStatus;

/**
 * Lists summons visible to the signed-in actor (staff within role/grade/section
 * scope and/or guardians for their represented students; SPEC-019 NOT-R04.3,
 * R05.1, R05.2).
 */
final readonly class ListSummonsQuery
{
    public function __construct(
        private SummonsRepository $summons,
        private AcademicScopeFacts $academic,
        private AudienceDirectory $audience,
        private NotificationAccess $access,
    ) {}

    public function __invoke(?string $status = null): SummonsBoardView
    {
        $actor = $this->access->resolveActor();
        $this->access->ensureCanAccessSummonsBoard($actor);

        $statusFilter = $status !== null && SummonsStatus::tryFrom(trim($status)) !== null
            ? trim($status)
            : null;

        /** @var array<int, Summons> $collected */
        $collected = [];

        if ($actor->canCreateSummons) {
            $staffItems = match (true) {
                $actor->isInstitutionWide => $this->summons->listFiltered(status: $statusFilter),
                $actor->isCoordinator => $this->summons->listFiltered(
                    status: $statusFilter,
                    gradeCodes: $actor->coordinatedGrades,
                ),
                default => $this->summons->listFiltered(
                    status: $statusFilter,
                    sectionIds: $actor->teacherSectionIds,
                    createdBy: $actor->accountId,
                ),
            };

            foreach ($staffItems as $item) {
                $collected[(int) $item->id()?->value] = $item;
            }
        }

        if ($actor->isGuardian && $actor->representedStudentIds !== []) {
            $guardianItems = $this->summons->listFiltered(
                status: $statusFilter,
                studentIds: $actor->representedStudentIds,
            );

            foreach ($guardianItems as $item) {
                $collected[(int) $item->id()?->value] = $item;
            }
        }

        $items = array_values($collected);
        usort($items, fn (Summons $a, Summons $b) => [
            $b->scheduledAt()->getTimestamp(),
            (int) $b->id()?->value,
        ] <=> [
            $a->scheduledAt()->getTimestamp(),
            (int) $a->id()?->value,
        ]);

        $studentIds = array_values(array_unique(array_map(fn (Summons $s) => $s->studentId(), $items)));
        $creatorIds = array_values(array_unique(array_map(fn (Summons $s) => $s->createdBy(), $items)));

        $students = $this->audience->studentIdentities($studentIds);
        $creators = $this->audience->staffByAccountIds($creatorIds);

        $sectionsById = [];

        foreach ($this->academic->activeYearSections() as $section) {
            $sectionsById[$section['id']] = "{$section['gradeName']} «{$section['letter']}»";
        }

        $policy = $this->access->policy();

        $rows = array_map(function (Summons $s) use ($students, $creators, $sectionsById, $policy, $actor): array {
            $student = $students[$s->studentId()] ?? null;
            $creator = $creators[$s->createdBy()] ?? null;

            return [
                'id' => (int) $s->id()?->value,
                'studentId' => $s->studentId(),
                'studentName' => $student['fullName'] ?? "Estudiante #{$s->studentId()}",
                'studentIdentification' => $student['identification'] ?? '',
                'sectionId' => $s->sectionId(),
                'sectionLabel' => $sectionsById[$s->sectionId()] ?? $s->gradeCode(),
                'gradeCode' => $s->gradeCode(),
                'createdBy' => $s->createdBy(),
                'createdByName' => $creator['name'] ?? "Usuario #{$s->createdBy()}",
                'scheduledAt' => $s->scheduledAt()->format('c'),
                'location' => $s->location(),
                'reasonCategory' => $s->reasonCategory()->value,
                'reasonLabel' => $s->reasonCategory()->label(),
                'detail' => $s->detail(),
                'status' => $s->status()->value,
                'statusLabel' => $s->status()->label(),
                'isFinal' => $s->status()->isFinal(),
                'rescheduleRequestedAt' => $s->rescheduleRequestedAt()?->format('c'),
                'rescheduleRequestNote' => $s->rescheduleRequestNote(),
                'confirmedAt' => $s->confirmedAt()?->format('c'),
                'closedAt' => $s->closedAt()?->format('c'),
                'outcomeNotes' => $s->outcomeNotes(),
                'cancelReason' => $s->cancelReason(),
                'canManage' => $policy->canManageSummons($actor, $s),
                'canRespond' => $policy->canRespondAsGuardian($actor, $s),
            ];
        }, $items);

        return new SummonsBoardView(
            items: $rows,
            canCreate: $actor->canCreateSummons,
            isGuardian: $actor->isGuardian,
            statusFilter: $statusFilter,
            reasonOptions: array_map(fn (SummonsReason $r) => ['value' => $r->value, 'label' => $r->label()], SummonsReason::cases()),
            statusOptions: array_map(fn (SummonsStatus $st) => ['value' => $st->value, 'label' => $st->label()], SummonsStatus::cases()),
        );
    }
}
