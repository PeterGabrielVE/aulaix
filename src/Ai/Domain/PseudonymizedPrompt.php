<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

/**
 * Sealed value object representing a prompt that has passed through
 * Pseudonymizer::seal() (ADR 0018, AIA-R01). AiPromptGateway accepts ONLY
 * this type so no use case can accidentally send raw student PII.
 */
final readonly class PseudonymizedPrompt
{
    public const string FORMAT_TEXT = 'text';

    public const string FORMAT_JSON = 'json';

    private function __construct(
        public AiFeature $feature,
        public string $systemInstruction,
        public string $userPrompt,
        public int $maxOutputChars,
        public string $responseFormat,
    ) {}

    /**
     * @internal Built exclusively by Pseudonymizer::seal().
     */
    public static function fromSealed(
        AiFeature $feature,
        string $systemInstruction,
        string $userPrompt,
        int $maxOutputChars,
        string $responseFormat = self::FORMAT_TEXT,
    ): self {
        return new self(
            feature: $feature,
            systemInstruction: $systemInstruction,
            userPrompt: $userPrompt,
            maxOutputChars: max(100, $maxOutputChars),
            responseFormat: $responseFormat === self::FORMAT_JSON ? self::FORMAT_JSON : self::FORMAT_TEXT,
        );
    }
}
