<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure;

use AulaX\Attendance\Application\Port\StudentFacts;
use AulaX\Students\Application\StudentDirectory;

/**
 * Reads minimal student identifying fields (never medical data: S-10, ASI-NF03)
 * in a single query via Students\Application\StudentDirectory (A-06).
 */
final readonly class StudentAttendanceFacts implements StudentFacts
{
    public function __construct(private StudentDirectory $students) {}

    public function byIds(array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $mapped = [];

        foreach ($this->students->enrollable($ids) as $student) {
            $mapped[$student->id] = [
                'id' => $student->id,
                'fullName' => $student->fullName,
                'identification' => $student->identification,
            ];
        }

        return $mapped;
    }

    public function find(int $studentId): ?array
    {
        if ($studentId <= 0) {
            return null;
        }

        return $this->byIds([$studentId])[$studentId] ?? null;
    }
}
