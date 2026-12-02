<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\ListRepresentedStudents;

final readonly class GuardianPortalIndexView
{
    /**
     * @param  list<RepresentedStudentCardView>  $students
     * @param  list<array{
     *     id: int,
     *     guardianName: string,
     *     studentName: ?string,
     *     text: string,
     *     status: string,
     *     submittedOn: string
     * }>  $corrections
     */
    public function __construct(
        public array $students,
        public array $corrections,
        public int $pendingSummonsTotal,
        public int $pendingCorrectionsTotal,
    ) {}
}
