<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class DescriptiveReportDraftView
{
    public function __construct(
        public string $draft,
        public string $notice,
        public int $remainingQuota,
    ) {}
}
