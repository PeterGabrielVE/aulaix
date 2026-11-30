<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure;

use AulaX\Attendance\Application\Port\SubjectFacts;
use AulaX\Catalogs\Application\Subjects;

/**
 * Reads subject names from Catalogs\Application\Subjects (A-06).
 */
final readonly class CatalogSubjectFacts implements SubjectFacts
{
    public function __construct(private Subjects $subjects) {}

    public function namesByIds(array $subjectIds): array
    {
        $ids = array_values(array_unique(array_filter($subjectIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $levels = array_values(array_unique(array_values($this->subjects->levelsOf($ids))));
        $names = [];
        $wanted = array_flip($ids);

        foreach ($levels as $level) {
            foreach ($this->subjects->ofLevel($level) as $subject) {
                if (isset($wanted[$subject['id']])) {
                    $names[$subject['id']] = $subject['name'];
                }
            }
        }

        return $names;
    }

    public function ofLevel(string $level): array
    {
        return array_map(
            fn (array $subject) => ['id' => (int) $subject['id'], 'name' => (string) $subject['name']],
            $this->subjects->ofLevel($level),
        );
    }
}
