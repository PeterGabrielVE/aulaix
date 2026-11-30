<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Sheet;

final readonly class SheetRowView
{
    public function __construct(
        public int $studentId,
        public string $fullName,
        public string $identification,
        public string $status,
        public ?string $note,
        public ?int $recordId,
        public bool $previouslyRecorded,
    ) {}
}
