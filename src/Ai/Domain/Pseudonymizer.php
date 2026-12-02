<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

/**
 * Pure domain service enforcing mandatory pseudonymization before any prompt
 * leaves the monolith (ADR 0018, F2-09, AIA-R01.1 – R01.4, EST-NF02).
 */
final readonly class Pseudonymizer
{
    public const string REDACTED = '[DATO_PROTEGIDO]';

    private const array ACCENT_MAP = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n',
    ];

    /**
     * Seals a prompt pair after scrubbing both known entities from $map and
     * free-text PII patterns (cédulas, school IDs, emails and Venezuelan phones).
     */
    public function seal(
        AiFeature $feature,
        string $systemInstruction,
        string $userPrompt,
        PseudonymMap $map,
        int $maxOutputChars,
        string $responseFormat = PseudonymizedPrompt::FORMAT_TEXT,
    ): PseudonymizedPrompt {
        return PseudonymizedPrompt::fromSealed(
            feature: $feature,
            systemInstruction: $this->scrub($systemInstruction, $map),
            userPrompt: $this->scrub($userPrompt, $map),
            maxOutputChars: $maxOutputChars,
            responseFormat: $responseFormat,
        );
    }

    /**
     * Replaces known personal strings (accent/case-insensitive) and scrubs
     * free-text Venezuelan IDs, school IDs, emails and phones.
     */
    public function scrub(string $text, PseudonymMap $map): string
    {
        if ($text === '') {
            return '';
        }

        $result = $text;

        foreach ($map->replacementsLongestFirst() as $entry) {
            $result = self::replaceInsensitive($result, $entry['needle'], $entry['token']);
        }

        // 1. Emails.
        $result = (string) preg_replace(
            '/\b[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}\b/u',
            self::REDACTED,
            $result,
        );

        // 2. Venezuelan cédulas (V-12345678, E 87654321, V12345678).
        $result = (string) preg_replace(
            '/(?<![A-Za-z0-9])[VEve]\s*-?\s*\d{6,9}(?!\d)/u',
            self::REDACTED,
            $result,
        );

        // 3. Venezuelan mobile & landline phone numbers (+58 414-1234567, 04121234567, 0212-5551234).
        $result = (string) preg_replace(
            '/(?<![A-Za-z0-9])(?:\+?58[\s\-]?|0)(?:4(?:12|14|16|24|26)|2\d{2})[\s\-]?\d{3}[\s\-]?\d{4}(?!\d)/u',
            self::REDACTED,
            $result,
        );

        // 4. 11-digit Venezuelan cédula escolar (e.g. 11915432100).
        $result = (string) preg_replace(
            '/(?<!\d)\d{11}(?!\d)/u',
            self::REDACTED,
            $result,
        );

        return $result;
    }

    /**
     * Restores only authorized display names in memory after generation.
     */
    public function restore(string $text, PseudonymMap $map): string
    {
        $restored = $text;

        foreach ($map->restorableNames() as $token => $displayName) {
            $restored = str_replace($token, $displayName, $restored);
        }

        return $restored;
    }

    private static function replaceInsensitive(string $haystack, string $needle, string $replacement): string
    {
        $normalizedNeedle = self::normalize($needle);

        if ($normalizedNeedle === '') {
            return $haystack;
        }

        // Build an accent-insensitive regex pattern for the needle.
        $chars = preg_split('//u', $normalizedNeedle, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $patternParts = array_map(static function (string $char): string {
            return match ($char) {
                'a' => '[aáàäâ]',
                'e' => '[eéèëê]',
                'i' => '[iíìïî]',
                'o' => '[oóòöô]',
                'u' => '[uúùüû]',
                'n' => '[nñ]',
                default => preg_quote($char, '/'),
            };
        }, $chars);

        $pattern = implode('', $patternParts);
        $startsWord = preg_match('/^[\p{L}\p{N}]/u', $normalizedNeedle) === 1;
        $endsWord = preg_match('/[\p{L}\p{N}]$/u', $normalizedNeedle) === 1;
        $prefix = $startsWord ? '(?<![\p{L}\p{N}_])' : '';
        $suffix = $endsWord ? '(?![\p{L}\p{N}_])' : '';

        return (string) preg_replace('/'.$prefix.$pattern.$suffix.'/iu', $replacement, $haystack);
    }

    private static function normalize(string $value): string
    {
        return strtr(mb_strtolower(trim($value), 'UTF-8'), self::ACCENT_MAP);
    }
}
