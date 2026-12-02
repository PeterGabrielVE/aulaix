<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Infrastructure;

use AulaX\AcademicCalendar\Application\ListSchoolYears\ListSchoolYearsHandler;
use AulaX\AcademicCalendar\Application\SchoolYearLookup;
use AulaX\AcademicCalendar\Application\SchoolYearNotFound;
use AulaX\AcademicStructure\Application\Grades\GradesQuery;
use AulaX\AcademicStructure\Application\Grades\GradeView;
use AulaX\AcademicStructure\Application\SectionsOfYear\SectionsOfYearQuery;
use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;
use AulaX\GuardianPortal\Application\Port\EnrollmentHistoryPort;

/**
 * Composes Enrollment, AcademicCalendar and AcademicStructure public queries
 * for the Guardian Portal (ADR 0009, A-06).
 */
final readonly class SchoolEnrollmentHistoryAdapter implements EnrollmentHistoryPort
{
    public function __construct(
        private SchoolYearLookup $yearLookup,
        private ListSchoolYearsHandler $listYears,
        private SectionsOfYearQuery $sections,
        private GradesQuery $grades,
        private SectionEnrollmentsOnDateQuery $enrollments,
    ) {}

    public function activeSchoolYearId(): ?int
    {
        return $this->yearLookup->activeYear();
    }

    public function currentPlacementsForStudents(int $schoolYearId, array $studentIds): array
    {
        $raw = $this->enrollments->currentPlacementsForStudents($schoolYearId, $studentIds);

        if ($raw === []) {
            return [];
        }

        $sectionLabels = $this->sectionMetadataForYear($schoolYearId);
        $mapped = [];

        foreach ($raw as $studentId => $placement) {
            $meta = $sectionLabels[$placement['sectionId']] ?? null;
            $gradeName = $meta['gradeName'] ?? $placement['gradeCode'];
            $letter = $meta['letter'] ?? '';

            $mapped[$studentId] = [
                'sectionId' => $placement['sectionId'],
                'gradeCode' => $placement['gradeCode'],
                'gradeName' => $gradeName,
                'level' => $placement['level'],
                'letter' => $letter,
                'sectionLabel' => $letter !== '' ? "{$gradeName} «{$letter}»" : $gradeName,
            ];
        }

        return $mapped;
    }

    public function enrolledYearsOf(int $studentId): array
    {
        $enrolledIds = array_flip($this->enrollments->enrolledYearIdsOf($studentId));

        if ($enrolledIds === []) {
            return [];
        }

        $years = [];

        foreach (($this->listYears)() as $year) {
            if (! isset($enrolledIds[$year->id])) {
                continue;
            }

            $termStatuses = [];

            foreach ($year->terms as $term) {
                $termStatuses[$term->number] = $term->status;
            }

            $years[] = [
                'id' => $year->id,
                'name' => $year->name,
                'status' => $year->status,
                'startsOn' => $year->startsOn,
                'termStatuses' => $termStatuses,
            ];
        }

        return $years;
    }

    public function placementInYear(int $schoolYearId, int $studentId): ?array
    {
        $placements = $this->enrollments->studentPlacementsInYear($schoolYearId, $studentId);

        if ($placements === []) {
            return null;
        }

        $chosen = $placements[count($placements) - 1];

        foreach ($placements as $candidate) {
            if ($candidate['isCurrent']) {
                $chosen = $candidate;
                break;
            }
        }

        $meta = $this->sectionMetadataForYear($schoolYearId)[$chosen['sectionId']] ?? null;
        $gradeName = $meta['gradeName'] ?? $chosen['gradeCode'];
        $letter = $meta['letter'] ?? '';

        return [
            'sectionId' => $chosen['sectionId'],
            'gradeCode' => $chosen['gradeCode'],
            'gradeName' => $gradeName,
            'level' => $chosen['level'],
            'letter' => $letter,
            'sectionLabel' => $letter !== '' ? "{$gradeName} «{$letter}»" : $gradeName,
        ];
    }

    /**
     * @return array<int, array{gradeName: string, letter: string}>
     */
    private function sectionMetadataForYear(int $schoolYearId): array
    {
        try {
            $summaries = ($this->sections)($schoolYearId);
        } catch (SchoolYearNotFound) {
            return [];
        }

        $gradesByCode = array_column(
            array_map(fn (GradeView $grade) => [$grade->code, $grade->name], ($this->grades)()),
            1,
            0,
        );

        $map = [];

        foreach ($summaries as $section) {
            $map[$section->id] = [
                'gradeName' => $gradesByCode[$section->grade] ?? $section->grade,
                'letter' => $section->letter,
            ];
        }

        return $map;
    }
}
