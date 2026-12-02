<?php

declare(strict_types=1);

use AulaX\GuardianPortal\Domain\AcademicProgressPolicy;

/**
 * SPEC-020 POR-R02.4, R02.6: open terms are flagged «inProgress», annual/final
 * scores stay hidden until all 3 terms or the year are closed, and empty terms
 * report hasEvaluations=false instead of false zeros.
 */
test('marks open terms as in-progress, hides provisional annual finals and avoids false zeros', function () {
    $policy = new AcademicProgressPolicy;

    $openYearTerms = [1 => 'closed', 2 => 'open', 3 => 'pending'];
    $closedYearTerms = [1 => 'closed', 2 => 'closed', 3 => 'closed'];

    $rawSubjects = [[
        'subjectId' => 10,
        'subjectName' => 'Matemática',
        'terms' => [
            1 => [
                'term' => 1,
                'average' => '16',
                'activities' => [['name' => 'Examen 1', 'date' => '2026-10-15', 'weight' => 100.0, 'display' => '16']],
            ],
            2 => [
                'term' => 2,
                'average' => '14',
                'activities' => [['name' => 'Taller 1', 'date' => '2027-01-20', 'weight' => 50.0, 'display' => '14']],
            ],
            3 => [
                'term' => 3,
                'average' => null,
                'activities' => [],
            ],
        ],
        'finalScore' => '15',
        'revision' => null,
        'finalAfterRevision' => '15',
        'failed' => false,
    ]];

    // Active year with open term 2: term 1 closed, term 2 inProgress, term 3 empty (no false zero), final withheld.
    $inProgress = $policy->applyToMediaSubjects($rawSubjects, 'active', $openYearTerms);
    expect($inProgress[0]['terms'][1]['inProgress'])->toBeFalse()
        ->and($inProgress[0]['terms'][1]['hasEvaluations'])->toBeTrue()
        ->and($inProgress[0]['terms'][2]['inProgress'])->toBeTrue()
        ->and($inProgress[0]['terms'][2]['hasEvaluations'])->toBeTrue()
        ->and($inProgress[0]['terms'][3]['hasEvaluations'])->toBeFalse()
        ->and($inProgress[0]['terms'][3]['average'])->toBeNull()
        ->and($inProgress[0]['finalScore'])->toBeNull()
        ->and($inProgress[0]['finalAfterRevision'])->toBeNull();

    // Closed year reveals final score & revision results.
    $finished = $policy->applyToMediaSubjects($rawSubjects, 'closed', $closedYearTerms);
    expect($finished[0]['finalScore'])->toBe('15')
        ->and($finished[0]['finalAfterRevision'])->toBe('15');

    // Primary marks: final literal withheld while active with open term, shown when all 3 terms closed.
    $primaryRaw = [
        '1' => ['literal' => 'A', 'description' => 'Excelente desempeño.', 'incomplete' => false],
        '2' => ['literal' => 'B', 'description' => 'Avance satisfactorio.', 'incomplete' => false],
        'final' => ['literal' => 'A', 'description' => 'Promovido.', 'incomplete' => false],
    ];
    $primaryOpen = $policy->applyToPrimaryMarks($primaryRaw, 'active', $openYearTerms);
    expect($primaryOpen['terms'][2]['inProgress'])->toBeTrue()
        ->and($primaryOpen['terms'][3]['hasEvaluations'])->toBeFalse()
        ->and($primaryOpen['final'])->toBeNull();

    $primaryClosed = $policy->applyToPrimaryMarks($primaryRaw, 'active', $closedYearTerms);
    expect($primaryClosed['final'])->not->toBeNull()
        ->and($primaryClosed['final']['literal'])->toBe('A');

    // Initial reports: flags open term and empty reports cleanly.
    $initial = $policy->applyToInitialReports([
        '1' => ['description' => 'Participa activamente.', 'incomplete' => false],
        '2' => ['description' => '   ', 'incomplete' => true],
    ], $openYearTerms);
    expect($initial[1]['hasEvaluations'])->toBeTrue()
        ->and($initial[2]['inProgress'])->toBeTrue()
        ->and($initial[2]['hasEvaluations'])->toBeFalse()
        ->and($initial[3]['hasEvaluations'])->toBeFalse();
});
