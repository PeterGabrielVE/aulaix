<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Sheet;

final readonly class AttendanceSheetView
{
    /**
     * @param  list<SheetRowView>  $rows
     */
    public function __construct(
        public int $schoolYearId,
        public string $schoolYearName,
        public string $schoolYearStatus,
        public int $sectionId,
        public string $gradeCode,
        public string $gradeName,
        public string $level,
        public string $sectionLetter,
        public string $mode,
        public ?int $subjectId,
        public ?string $subjectName,
        public string $occurredOn,
        public ?int $term,
        public ?string $termStatus,
        public ?int $sessionId,
        public bool $alreadyRecorded,
        public bool $canEdit,
        public bool $requiresCorrectionReason,
        public ?string $closedTermCorrectionReason,
        public ?string $readOnlyMessage,
        public array $rows,
    ) {}
}
