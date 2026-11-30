<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\RecordSession;

final readonly class RecordAttendanceSessionCommand
{
    /**
     * @param  list<array{studentId: int, status: string, note: ?string}>  $entries
     */
    public function __construct(
        public int $schoolYearId,
        public int $sectionId,
        public ?int $subjectId,
        public string $occurredOn,
        public array $entries,
        public ?string $correctionReason = null,
    ) {}
}
