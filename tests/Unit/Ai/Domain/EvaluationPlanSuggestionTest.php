<?php

declare(strict_types=1);

use AulaX\Ai\Domain\EvaluationPlanSuggestion;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * SPEC-021 AIA-R04.1, R04.2: Media General evaluation plan suggestions must
 * contain 2..8 valid activities whose weights sum to exactly 100.00 %.
 */
test('validates 2 to 8 activities summing to exactly 100 percent', function () {
    // Exact 100 % passes untouched.
    $exact = EvaluationPlanSuggestion::fromRaw([
        ['name' => 'Prueba diagnóstica', 'description' => 'Evaluación escrita', 'weight' => 25],
        ['name' => 'Taller práctico', 'description' => 'Resolución de ejercicios', 'weight' => 35],
        ['name' => 'Examen final', 'description' => 'Cierre de lapso', 'weight' => 40],
    ]);
    expect($exact->activities)->toHaveCount(3)
        ->and($exact->totalWeight())->toBe(100.0);

    // Minor rounding drift (33.33 x 3 = 99.99) is normalized onto the last activity -> 100.00 %.
    $normalized = EvaluationPlanSuggestion::fromRaw([
        ['name' => 'Actividad 1', 'weight' => 33.33],
        ['name' => 'Actividad 2', 'weight' => 33.33],
        ['name' => 'Actividad 3', 'weight' => 33.33],
    ]);
    expect($normalized->totalWeight())->toBe(100.0)
        ->and($normalized->activities[2]['weight'])->toBe(33.34);

    // Rejects < 2, > 8, non-positive weights, empty names or sums far from 100 %.
    expect(fn () => EvaluationPlanSuggestion::fromRaw([['name' => 'Única', 'weight' => 100]]))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => EvaluationPlanSuggestion::fromRaw(array_fill(0, 9, ['name' => 'Act', 'weight' => 11.11])))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => EvaluationPlanSuggestion::fromRaw([
            ['name' => 'Act 1', 'weight' => 0],
            ['name' => 'Act 2', 'weight' => 100],
        ]))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => EvaluationPlanSuggestion::fromRaw([
            ['name' => 'Act 1', 'weight' => 30],
            ['name' => 'Act 2', 'weight' => 30],
        ]))->toThrow(BusinessRuleViolation::class);
});
