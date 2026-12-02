<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Domain;

/**
 * Pure domain rule for ordering a student's enrolled school years and choosing
 * the consulted year in the Guardian Portal (SPEC-020 POR-R01.2 – R01.5; ADR 0009).
 */
final readonly class AcademicYearSelector
{
    /**
     * @param  list<array{id: int, name: string, status: string, startsOn: string}>  $enrolledYears
     * @return array{
     *     years: list<array{id: int, name: string, status: string, startsOn: string}>,
     *     selectedYearId: ?int
     * }
     */
    public function select(array $enrolledYears, ?int $requestedYearId = null): array
    {
        if ($enrolledYears === []) {
            return [
                'years' => [],
                'selectedYearId' => null,
            ];
        }

        $ordered = array_values($enrolledYears);
        usort($ordered, static fn (array $a, array $b): int => [$b['startsOn'], $b['id']] <=> [$a['startsOn'], $a['id']]);

        if ($requestedYearId !== null) {
            foreach ($ordered as $year) {
                if ($year['id'] === $requestedYearId) {
                    return [
                        'years' => $ordered,
                        'selectedYearId' => $requestedYearId,
                    ];
                }
            }
        }

        foreach ($ordered as $year) {
            if ($year['status'] === 'active') {
                return [
                    'years' => $ordered,
                    'selectedYearId' => $year['id'],
                ];
            }
        }

        return [
            'years' => $ordered,
            'selectedYearId' => $ordered[0]['id'],
        ];
    }
}
