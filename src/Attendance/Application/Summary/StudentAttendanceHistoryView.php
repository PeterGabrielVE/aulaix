<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

final readonly class StudentAttendanceHistoryView
{
    /**
     * @param  list<array{id: int, name: string, status: string}>  $availableYears
     * @param  array<int, TermAttendanceSummaryView>  $terms
     * @param  list<SubjectAttendanceSummaryView>  $subjects
     * @param  list<AttendanceRecordDetailView>  $records
     */
    public function __construct(
        public int $studentId,
        public string $studentFullName,
        public string $studentIdentification,
        public ?int $schoolYearId,
        public ?string $schoolYearName,
        public ?string $schoolYearStatus,
        public ?int $selectedTerm,
        public bool $canJustify,
        public array $availableYears,
        public array $terms,
        public TermAttendanceSummaryView $annual,
        public array $subjects,
        public array $records,
    ) {}
}
