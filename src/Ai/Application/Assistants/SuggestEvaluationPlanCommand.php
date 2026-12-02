<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

final readonly class SuggestEvaluationPlanCommand
{
    public function __construct(
        public int $accountId,
        public int $schoolYearId,
        public int $sectionId,
        public int $subjectId,
        public int $term,
        public string $topics,
        public int $activityCount = 4,
    ) {}
}
