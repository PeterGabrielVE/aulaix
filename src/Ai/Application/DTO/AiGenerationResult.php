<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\DTO;

final readonly class AiGenerationResult
{
    public function __construct(
        public string $text,
        public string $provider,
        public ?string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $latencyMs,
    ) {}
}
