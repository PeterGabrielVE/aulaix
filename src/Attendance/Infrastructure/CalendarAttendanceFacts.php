<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure;

use AulaX\AcademicCalendar\Application\ListSchoolYears\ListSchoolYearsHandler;
use AulaX\AcademicCalendar\Application\ListSchoolYears\SchoolYearView;
use AulaX\AcademicCalendar\Application\ListSchoolYears\TermView;
use AulaX\AcademicCalendar\Application\SchoolYearLookup;
use AulaX\Attendance\Application\Port\CalendarFacts;

/**
 * Reads school years, term ranges and statuses from AcademicCalendar\Application (A-06).
 */
final readonly class CalendarAttendanceFacts implements CalendarFacts
{
    public function __construct(
        private ListSchoolYearsHandler $years,
        private SchoolYearLookup $yearLookup,
    ) {}

    public function activeSchoolYearId(): ?int
    {
        return $this->yearLookup->activeYear();
    }

    public function schoolYears(): array
    {
        return array_map(
            fn (SchoolYearView $year) => $this->mapYear($year),
            ($this->years)(),
        );
    }

    public function schoolYear(int $schoolYearId): ?array
    {
        foreach (($this->years)() as $year) {
            if ($year->id === $schoolYearId) {
                return $this->mapYear($year);
            }
        }

        return null;
    }

    public function termForDate(int $schoolYearId, string $date): ?array
    {
        $year = $this->schoolYear($schoolYearId);

        if ($year === null) {
            return null;
        }

        foreach ($year['terms'] as $term) {
            if ($date >= $term['startsOn'] && $date <= $term['endsOn']) {
                return $term;
            }
        }

        return null;
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     status: string,
     *     startsOn: string,
     *     endsOn: string,
     *     terms: list<array{number: int, startsOn: string, endsOn: string, status: string}>
     * }
     */
    private function mapYear(SchoolYearView $year): array
    {
        return [
            'id' => $year->id,
            'name' => $year->name,
            'status' => $year->status,
            'startsOn' => $year->startsOn,
            'endsOn' => $year->endsOn,
            'terms' => array_map(
                fn (TermView $term) => [
                    'number' => $term->number,
                    'startsOn' => $term->startsOn,
                    'endsOn' => $term->endsOn,
                    'status' => $term->status,
                ],
                $year->terms,
            ),
        ];
    }
}
