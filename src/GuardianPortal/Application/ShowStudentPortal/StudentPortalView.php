<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\ShowStudentPortal;

final readonly class StudentPortalView
{
    /**
     * @param  array{
     *     id: int,
     *     givenNames: string,
     *     familyNames: string,
     *     sex: string,
     *     birthDate: string,
     *     nationality: string,
     *     identificationType: string,
     *     identification: string,
     *     address: ?string,
     *     emergencyPhone: ?string,
     *     status: string,
     *     guardians: list<array{name: string, relationship: string, isLegal: bool}>
     * }  $student
     * @param  list<array{id: int, name: string, status: string, startsOn: string}>  $enrolledYears
     * @param  ?array{sectionId: int, gradeCode: string, gradeName: string, level: string, letter: string, sectionLabel: string}  $placement
     * @param  ?array<string, mixed>  $academics
     * @param  ?array<string, mixed>  $attendance
     * @param  list<array{id: int, kind: string, kindLabel: string, schoolYearId: ?int, term: ?int, periodLabel: string, issuedAt: string, expiresAt: ?string}>  $documents
     * @param  list<array{id: int, scheduledAt: string, location: string, reasonCategory: string, reasonLabel: string, detail: string, status: string, statusLabel: string, isFinal: bool, createdByName: string, rescheduleRequestNote: ?string, outcomeNotes: ?string, cancelReason: ?string}>  $summons
     */
    public function __construct(
        public array $student,
        public array $enrolledYears,
        public ?int $selectedYearId,
        public ?string $selectedYearName,
        public ?string $selectedYearStatus,
        public ?array $placement,
        public ?array $academics,
        public ?array $attendance,
        public array $documents,
        public array $summons,
    ) {}
}
