<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\ListRepresentedStudents;

final readonly class RepresentedStudentCardView
{
    public function __construct(
        public int $id,
        public string $fullName,
        public string $identification,
        public string $status,
        public ?string $sectionLabel,
        public ?string $level,
        public bool $attendanceAtRisk,
        public int $pendingSummonsCount,
        public int $validDocumentsCount,
    ) {}
}
