<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

/**
 * Subject catalog names port over Catalogs\Application (A-06).
 */
interface SubjectFacts
{
    /**
     * @param  list<int>  $subjectIds
     * @return array<int, string>
     */
    public function namesByIds(array $subjectIds): array;

    /**
     * @return list<array{id: int, name: string}>
     */
    public function ofLevel(string $level): array;
}
