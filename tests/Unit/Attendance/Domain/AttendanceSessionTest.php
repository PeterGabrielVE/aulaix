<?php

declare(strict_types=1);

use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Attendance\Domain\JustificationReason;
use AulaX\Shared\Domain\BusinessRuleViolation;

test('enforces level mode, justification notes, closed-term reasons and idempotent entry updates', function () {
    $date = new DateTimeImmutable('2026-10-15');
    $now = new DateTimeImmutable('2026-10-15 08:30:00');
    $later = new DateTimeImmutable('2026-10-15 10:00:00');

    // Daily mode (Inicial/Primaria) rejects subject_id; BySubject (Media) requires it.
    expect(fn () => AttendanceSession::record(
        schoolYearId: 1,
        term: 1,
        sectionId: 10,
        mode: AttendanceMode::forLevel('primaria'),
        subjectId: 5,
        occurredOn: $date,
        rawEntries: [['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null]],
        actorId: 9,
        now: $now,
    ))->toThrow(BusinessRuleViolation::class);

    expect(fn () => AttendanceSession::record(
        schoolYearId: 1,
        term: 1,
        sectionId: 11,
        mode: AttendanceMode::forLevel('media_general'),
        subjectId: null,
        occurredOn: $date,
        rawEntries: [['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null]],
        actorId: 9,
        now: $now,
    ))->toThrow(BusinessRuleViolation::class);

    // Justified requires non-empty note <= 300 chars.
    expect(fn () => AttendanceSession::record(
        schoolYearId: 1,
        term: 1,
        sectionId: 10,
        mode: AttendanceMode::Daily,
        subjectId: null,
        occurredOn: $date,
        rawEntries: [['studentId' => 1, 'status' => AttendanceStatus::Justified, 'note' => '   ']],
        actorId: 9,
        now: $now,
    ))->toThrow(BusinessRuleViolation::class);

    expect(fn () => AttendanceSession::record(
        schoolYearId: 1,
        term: 1,
        sectionId: 10,
        mode: AttendanceMode::Daily,
        subjectId: null,
        occurredOn: $date,
        rawEntries: [['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => str_repeat('a', 301)]],
        actorId: 9,
        now: $now,
    ))->toThrow(BusinessRuleViolation::class);

    // Duplicate student in same session rejected.
    expect(fn () => AttendanceSession::record(
        schoolYearId: 1,
        term: 1,
        sectionId: 10,
        mode: AttendanceMode::Daily,
        subjectId: null,
        occurredOn: $date,
        rawEntries: [
            ['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null],
            ['studentId' => 1, 'status' => AttendanceStatus::Absent, 'note' => null],
        ],
        actorId: 9,
        now: $now,
    ))->toThrow(BusinessRuleViolation::class);

    // Closed term requires a correction reason.
    expect(fn () => AttendanceSession::record(
        schoolYearId: 1,
        term: 1,
        sectionId: 10,
        mode: AttendanceMode::Daily,
        subjectId: null,
        occurredOn: $date,
        rawEntries: [['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null]],
        actorId: 9,
        now: $now,
        isClosedTerm: true,
        rawCorrectionReason: '',
    ))->toThrow(BusinessRuleViolation::class);

    // Record valid session with mixed statuses.
    $session = AttendanceSession::record(
        schoolYearId: 1,
        term: 1,
        sectionId: 10,
        mode: AttendanceMode::Daily,
        subjectId: null,
        occurredOn: $date,
        rawEntries: [
            ['studentId' => 1, 'status' => AttendanceStatus::Present, 'note' => null],
            ['studentId' => 2, 'status' => AttendanceStatus::Absent, 'note' => null],
            ['studentId' => 3, 'status' => AttendanceStatus::Justified, 'note' => 'Reposo médico'],
        ],
        actorId: 9,
        now: $now,
    );

    expect($session->entries())->toHaveCount(3)
        ->and($session->entryFor(3)?->justifiedBy)->toBe(9)
        ->and($session->entryFor(3)?->justifiedAt?->format('Y-m-d H:i:s'))->toBe('2026-10-15 08:30:00');

    // Updating preserves justification metadata of unchanged justified entry and keeps prior students.
    $session->updateEntries(
        rawEntries: [
            ['studentId' => 2, 'status' => AttendanceStatus::Absent, 'note' => 'Sin aviso'],
            ['studentId' => 3, 'status' => AttendanceStatus::Justified, 'note' => 'Reposo médico'],
        ],
        actorId: 12,
        now: $later,
    );

    expect($session->entries())->toHaveCount(3)
        ->and($session->entryFor(1)?->status)->toBe(AttendanceStatus::Present)
        ->and($session->entryFor(3)?->justifiedBy)->toBe(9)
        ->and($session->entryFor(3)?->justifiedAt?->format('Y-m-d H:i:s'))->toBe('2026-10-15 08:30:00')
        ->and($session->updatedBy())->toBe(12);

    // Justifying a non-absent entry fails; justifying an absent entry succeeds and sets closed-term reason when closed.
    expect(fn () => $session->justifyStudent(1, JustificationReason::of('Error'), 12, $later))
        ->toThrow(BusinessRuleViolation::class);

    $session->justifyStudent(2, JustificationReason::of('Consulta odontológica'), 15, $later, isClosedTerm: true);

    expect($session->entryFor(2)?->status)->toBe(AttendanceStatus::Justified)
        ->and($session->entryFor(2)?->note->value)->toBe('Consulta odontológica')
        ->and($session->entryFor(2)?->justifiedBy)->toBe(15)
        ->and($session->closedTermCorrectionReason()?->value)->toBe('Consulta odontológica');
});
