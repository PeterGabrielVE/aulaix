<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class AiWorkspaceView
{
    /**
     * @param  list<array{id: int, gradeCode: string, gradeName: string, level: string, letter: string, label: string, students: list<array{id: int, fullName: string}>}>  $reportSections
     * @param  list<array{id: int, gradeCode: string, gradeName: string, level: string, letter: string, label: string, subjects: list<array{id: int, name: string}>}>  $planSections
     * @param  list<array{id: int, gradeCode: string, gradeName: string, level: string, letter: string, label: string}>  $riskSections
     */
    public function __construct(
        public bool $enabled,
        public ?int $activeYearId,
        public ?string $activeYearName,
        public ?int $openTerm,
        public bool $canDraftAnnouncements,
        public bool $canDraftSummons,
        public array $reportSections,
        public array $planSections,
        public array $riskSections,
        public ?AiUsageSummaryView $usage,
    ) {}
}
