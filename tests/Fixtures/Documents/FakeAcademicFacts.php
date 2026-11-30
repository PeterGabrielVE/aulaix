<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\Port\AcademicFacts;

final class FakeAcademicFacts implements AcademicFacts
{
    public ?int $activeYearId = 1;

    /** @var array<int, array{id: int, name: string, status: string}> */
    public array $years = [
        1 => ['id' => 1, 'name' => '2026-2027', 'status' => 'active'],
    ];

    /** @var array<string, string> "yearId:term" => status */
    public array $termStatuses = [
        '1:1' => 'closed',
        '1:2' => 'open',
        '1:3' => 'pending',
    ];

    /** @var array<string, string> "yearId:term" => Y-m-d */
    public array $termEndDates = [
        '1:1' => '2026-12-15',
        '1:2' => '2027-03-31',
        '1:3' => '2027-07-15',
    ];

    /** @var array<string, array{id: int, schoolYearId: int, gradeCode: string, gradeName: string, level: string, letter: string}> */
    public array $sections = [];

    /** @var array<int, list<string>> */
    public array $coordinated = [];

    public function activeSchoolYearId(): ?int
    {
        return $this->activeYearId;
    }

    public function schoolYearName(int $schoolYearId): ?string
    {
        return $this->years[$schoolYearId]['name'] ?? null;
    }

    public function schoolYears(): array
    {
        return array_values($this->years);
    }

    public function termStatus(int $schoolYearId, int $term): ?string
    {
        return $this->termStatuses["{$schoolYearId}:{$term}"] ?? null;
    }

    public function termEndDate(int $schoolYearId, int $term): ?string
    {
        return $this->termEndDates["{$schoolYearId}:{$term}"] ?? null;
    }

    public function section(int $schoolYearId, int $sectionId): ?array
    {
        return $this->sections["{$schoolYearId}:{$sectionId}"] ?? null;
    }

    public function coordinatedGrades(int $accountId): array
    {
        return $this->coordinated[$accountId] ?? [];
    }
}
