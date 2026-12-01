<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

final readonly class SummonsBoardView
{
    /**
     * @param  list<array{
     *     id: int,
     *     studentId: int,
     *     studentName: string,
     *     studentIdentification: string,
     *     sectionId: int,
     *     sectionLabel: string,
     *     gradeCode: string,
     *     createdBy: int,
     *     createdByName: string,
     *     scheduledAt: string,
     *     location: string,
     *     reasonCategory: string,
     *     reasonLabel: string,
     *     detail: string,
     *     status: string,
     *     statusLabel: string,
     *     isFinal: bool,
     *     rescheduleRequestedAt: ?string,
     *     rescheduleRequestNote: ?string,
     *     confirmedAt: ?string,
     *     closedAt: ?string,
     *     outcomeNotes: ?string,
     *     cancelReason: ?string,
     *     canManage: bool,
     *     canRespond: bool
     * }>  $items
     * @param  list<array{value: string, label: string}>  $reasonOptions
     * @param  list<array{value: string, label: string}>  $statusOptions
     */
    public function __construct(
        public array $items,
        public bool $canCreate,
        public bool $isGuardian,
        public ?string $statusFilter,
        public array $reasonOptions,
        public array $statusOptions,
    ) {}
}
