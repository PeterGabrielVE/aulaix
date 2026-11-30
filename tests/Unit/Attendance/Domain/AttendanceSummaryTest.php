<?php

declare(strict_types=1);

use AulaX\Attendance\Domain\AttendanceSummary;

test('computes effective attendance percentage and flags risk strictly below 75 percent', function () {
    $empty = AttendanceSummary::empty();
    expect($empty->totalSessions)->toBe(0)
        ->and($empty->hasRecords())->toBeFalse()
        ->and($empty->effectivePercentage())->toBeNull()
        ->and($empty->isAtRisk())->toBeFalse();

    // 3/4 = 75.0 % exact threshold -> NOT at risk (strictly below 75.0 %).
    $atThreshold = AttendanceSummary::fromCounts(present: 1, late: 1, unjustifiedAbsences: 1, justifiedAbsences: 1);
    expect($atThreshold->totalSessions)->toBe(4)
        ->and($atThreshold->effectivePercentage())->toBe(75.0)
        ->and($atThreshold->isAtRisk())->toBeFalse();

    // 749/1000 = 74.9 % -> at risk.
    $justBelow = AttendanceSummary::fromCounts(present: 700, late: 29, unjustifiedAbsences: 251, justifiedAbsences: 20);
    expect($justBelow->effectivePercentage())->toBe(74.9)
        ->and($justBelow->isAtRisk())->toBeTrue();

    // Justified absences do not reduce effective attendance percentage (ASI-R05.2).
    $onlyJustified = AttendanceSummary::fromCounts(present: 5, late: 0, unjustifiedAbsences: 0, justifiedAbsences: 5);
    expect($onlyJustified->effectivePercentage())->toBe(100.0)
        ->and($onlyJustified->unjustifiedAbsences)->toBe(0)
        ->and($onlyJustified->justifiedAbsences)->toBe(5)
        ->and($onlyJustified->isAtRisk())->toBeFalse();

    // Addition aggregates cleanly across terms.
    $combined = $atThreshold->add(AttendanceSummary::fromCounts(present: 2, late: 0, unjustifiedAbsences: 2, justifiedAbsences: 0));
    expect($combined->totalSessions)->toBe(8)
        ->and($combined->effectivePercentage())->toBe(62.5)
        ->and($combined->isAtRisk())->toBeTrue();
});
