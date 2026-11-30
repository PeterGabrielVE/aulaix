<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\Port\EvaluationFacts;

final class FakeEvaluationFacts implements EvaluationFacts
{
    /** @var array<int, array{level: string, subjects: list<array<string, mixed>>, pendings: list<array<string, mixed>>, primaryMarks: array<string, array<string, mixed>>, initialReports: array<string, array<string, mixed>>}> */
    public array $snapshots = [];

    public function reportCards(int $schoolYearId, int $sectionId, array $studentIds, ?int $term): array
    {
        $result = [];

        foreach ($studentIds as $id) {
            if (isset($this->snapshots[$id])) {
                $result[$id] = $this->snapshots[$id];
            }
        }

        return $result;
    }
}
