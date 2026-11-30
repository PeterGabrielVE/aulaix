<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

/**
 * Read port over AcademicCalendar\Application (A-06).
 *
 * @phpstan-type TermFact array{number: int, startsOn: string, endsOn: string, status: string}
 * @phpstan-type SchoolYearFact array{id: int, name: string, status: string, startsOn: string, endsOn: string, terms: list<TermFact>}
 */
interface CalendarFacts
{
    public function activeSchoolYearId(): ?int;

    /**
     * @return list<SchoolYearFact>
     */
    public function schoolYears(): array;

    /**
     * @return ?SchoolYearFact
     */
    public function schoolYear(int $schoolYearId): ?array;

    /**
     * Finds the term whose [startsOn, endsOn] contains $date ('Y-m-d').
     *
     * @return ?TermFact
     */
    public function termForDate(int $schoolYearId, string $date): ?array;
}
