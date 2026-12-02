<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Validated Media General evaluation plan suggestion (AIA-R04.1, R04.2):
 * enforces 2..8 activities with positive percentage weights summing to
 * exactly 100.00 % (10 000 hundredths), coherent with SPEC-011 EVA-R01.
 */
final readonly class EvaluationPlanSuggestion
{
    public const int MIN_ACTIVITIES = 2;

    public const int MAX_ACTIVITIES = 8;

    public const int TOTAL_HUNDREDTHS = 10_000;

    /**
     * @param  list<array{name: string, description: string, weight: float, weightHundredths: int}>  $activities
     */
    private function __construct(public array $activities) {}

    /**
     * Validates an exact-100 % list (normalizing minor LLM rounding drift of
     * up to +/- 5 percentage points onto the final activity so the suggestion
     * always satisfies EVA-R01).
     *
     * @param  list<array{name: string, description?: string, weight: int|float|string}>  $rawActivities
     *
     * @throws BusinessRuleViolation
     */
    public static function fromRaw(array $rawActivities): self
    {
        $count = count($rawActivities);

        if ($count < self::MIN_ACTIVITIES || $count > self::MAX_ACTIVITIES) {
            throw BusinessRuleViolation::onField(
                'activity_count',
                'El plan sugerido debe tener entre '.self::MIN_ACTIVITIES.' y '.self::MAX_ACTIVITIES.' actividades.',
            );
        }

        $items = [];
        $sumHundredths = 0;

        foreach ($rawActivities as $index => $raw) {
            $name = mb_substr(trim((string) ($raw['name'] ?? '')), 0, 120);
            $description = mb_substr(trim((string) ($raw['description'] ?? '')), 0, 300);
            $numeric = is_numeric($raw['weight'] ?? null) ? (float) $raw['weight'] : 0.0;
            $hundredths = (int) round($numeric * 100);

            if ($name === '') {
                throw BusinessRuleViolation::onField('activities', 'Cada actividad sugerida debe tener un nombre.');
            }

            if ($hundredths <= 0 || $hundredths >= self::TOTAL_HUNDREDTHS) {
                throw BusinessRuleViolation::onField('activities', "La ponderación de la actividad #{$index} debe ser mayor que 0 % y menor que 100 %.");
            }

            $sumHundredths += $hundredths;
            $items[] = [
                'name' => $name,
                'description' => $description,
                'weight' => round($hundredths / 100, 2),
                'weightHundredths' => $hundredths,
            ];
        }

        $drift = self::TOTAL_HUNDREDTHS - $sumHundredths;

        if (abs($drift) > 500) {
            throw BusinessRuleViolation::onField('activities', 'Las ponderaciones sugeridas deben sumar exactamente 100 %.');
        }

        if ($drift !== 0) {
            $lastIndex = $count - 1;
            $adjusted = $items[$lastIndex]['weightHundredths'] + $drift;

            if ($adjusted <= 0) {
                throw BusinessRuleViolation::onField('activities', 'Las ponderaciones sugeridas deben sumar exactamente 100 %.');
            }

            $items[$lastIndex]['weightHundredths'] = $adjusted;
            $items[$lastIndex]['weight'] = round($adjusted / 100, 2);
        }

        return new self($items);
    }

    public function totalWeight(): float
    {
        $sum = array_sum(array_column($this->activities, 'weightHundredths'));

        return round($sum / 100, 2);
    }
}
