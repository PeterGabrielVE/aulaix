<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Summary;

final readonly class AttendanceAlertsBoardView
{
    /**
     * @param  list<array{id: int, name: string, status: string, terms: list<array{number: int, startsOn: string, endsOn: string, status: string}>}>  $schoolYears
     * @param  list<array{
     *     id: int,
     *     gradeCode: string,
     *     gradeName: string,
     *     level: string,
     *     letter: string,
     *     mode: string,
     *     canRecordDaily: bool,
     *     subjects: list<array{id: int, name: string, canRecord: bool}>
     * }>  $accessibleSections
     * @param  list<StudentRiskRowView>  $rows
     */
    public function __construct(
        public ?int $schoolYearId,
        public ?string $schoolYearName,
        public ?string $schoolYearStatus,
        public ?int $selectedTerm,
        public ?string $selectedGrade,
        public ?int $selectedSectionId,
        public bool $onlyAtRisk,
        public bool $canManage,
        public string $today,
        public array $schoolYears,
        public array $accessibleSections,
        public int $totalStudents,
        public int $atRiskCount,
        public array $rows,
    ) {}
}
