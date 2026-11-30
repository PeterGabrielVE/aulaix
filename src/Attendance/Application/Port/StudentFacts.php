<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Port;

/**
 * Minimal student identity port (constitution S-10, ASI-NF03): exposes only
 * id, fullName and identification — never medical/health fields (SPEC-009).
 */
interface StudentFacts
{
    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{id: int, fullName: string, identification: string}>
     */
    public function byIds(array $studentIds): array;

    /**
     * @return ?array{id: int, fullName: string, identification: string}
     */
    public function find(int $studentId): ?array;
}
