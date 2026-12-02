<?php

declare(strict_types=1);

use AulaX\GuardianPortal\Domain\AcademicYearSelector;

/**
 * SPEC-020 POR-R01.2 – R01.5: pure domain ordering and default selection of
 * enrolled school years (active year default, closed years, retired/unenrolled).
 */
test('orders enrolled years newest first, defaults to active year and handles retired or unenrolled students', function () {
    $selector = new AcademicYearSelector;

    // 1. Unenrolled student returns empty list and null selectedYearId (POR-R01.5).
    expect($selector->select([]))->toBe(['years' => [], 'selectedYearId' => null]);

    // 2. Active year is selected by default even if older/newer planned year exists; list is newest first (POR-R01.2).
    $years = [
        ['id' => 1, 'name' => '2024-2025', 'status' => 'closed', 'startsOn' => '2024-09-16'],
        ['id' => 2, 'name' => '2025-2026', 'status' => 'closed', 'startsOn' => '2025-09-16'],
        ['id' => 3, 'name' => '2026-2027', 'status' => 'active', 'startsOn' => '2026-09-16'],
    ];
    $default = $selector->select($years);
    expect(array_column($default['years'], 'id'))->toBe([3, 2, 1])
        ->and($default['selectedYearId'])->toBe(3);

    // 3. Explicit closed year selection switches consulted year (POR-R01.3).
    $historical = $selector->select($years, requestedYearId: 1);
    expect($historical['selectedYearId'])->toBe(1);

    // 4. Unknown/unenrolled year ID falls back safely to active year.
    expect($selector->select($years, requestedYearId: 999)['selectedYearId'])->toBe(3);

    // 5. Retired student enrolled only in closed years defaults to most recent closed year (POR-R01.4).
    $closedOnly = [
        ['id' => 1, 'name' => '2024-2025', 'status' => 'closed', 'startsOn' => '2024-09-16'],
        ['id' => 2, 'name' => '2025-2026', 'status' => 'closed', 'startsOn' => '2025-09-16'],
    ];
    expect($selector->select($closedOnly)['selectedYearId'])->toBe(2);
});
