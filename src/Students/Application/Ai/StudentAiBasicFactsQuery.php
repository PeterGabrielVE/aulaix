<?php

declare(strict_types=1);

namespace AulaX\Students\Application\Ai;

use AulaX\Students\Application\Enrollable\EnrollableStudent;
use AulaX\Students\Application\ShowStudent\GuardianLinkView;
use AulaX\Students\Application\StudentDirectory;

/**
 * Public Application read query for SPEC-021 Ai (A-06, AIA-R01.3, EST-NF02):
 * returns ONLY basic identity fields needed for in-memory pseudonymization —
 * NEVER reads or exposes allergies, medical_conditions or disability.
 * Caller enforces academic scope.
 */
final readonly class StudentAiBasicFactsQuery
{
    public function __construct(private StudentDirectory $directory) {}

    /**
     * @return ?array{
     *     studentId: int,
     *     givenNames: string,
     *     familyNames: string,
     *     identification: string,
     *     address: ?string,
     *     emergencyPhone: ?string,
     *     guardians: list<array{givenNames: string, familyNames: string, document: ?string, phone: ?string, email: ?string}>
     * }
     */
    public function forStudent(int $studentId): ?array
    {
        $view = $this->directory->student($studentId, includeHealth: false);

        if ($view === null) {
            return null;
        }

        return [
            'studentId' => $view->id,
            'givenNames' => $view->givenNames,
            'familyNames' => $view->familyNames,
            'identification' => $view->identification,
            'address' => $view->address,
            'emergencyPhone' => $view->emergencyPhone,
            'guardians' => array_map(fn (GuardianLinkView $g) => [
                'givenNames' => $g->givenNames,
                'familyNames' => $g->familyNames,
                'document' => $g->document,
                'phone' => $g->phone,
                'email' => $g->email,
            ], $view->guardians),
        ];
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<array{id: int, fullName: string}>
     */
    public function namesByIds(array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        return array_map(
            fn (EnrollableStudent $student) => ['id' => $student->id, 'fullName' => $student->fullName],
            $this->directory->enrollable($ids),
        );
    }
}
