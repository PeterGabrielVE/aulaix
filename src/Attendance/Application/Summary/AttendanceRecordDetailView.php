<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

final readonly class AttendanceRecordDetailView
{
    public function __construct(
        public int $recordId,
        public int $sessionId,
        public int $term,
        public string $occurredOn,
        public ?int $subjectId,
        public ?string $subjectName,
        public string $sectionLabel,
        public string $status,
        public string $statusLabel,
        public ?string $note,
        public ?string $justifiedAt,
        public bool $canJustify,
    ) {}
}
