<?php

declare(strict_types=1);

use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\Hooks\NotifyOnAttendanceRisk;
use AulaX\Notifications\Application\Hooks\NotifyOnReportCardIssued;
use AulaX\Notifications\Application\Hooks\NotifyOnTermTransition;
use AulaX\Notifications\Domain\NotificationCategory;
use Tests\Fixtures\Notifications\FakeNotificationWorld;
use Tests\Fixtures\Notifications\InMemoryNotificationPreferencesRepository;
use Tests\Fixtures\Notifications\InMemoryNotificationStore;
use Tests\Fixtures\Notifications\RecordingDeliveryChannel;
use Tests\Fixtures\Shared\FixedClock;

/**
 * SPEC-019 NOT-R02.4, NOT-R03.1 – R03.5: automatic triggers on term close/reopen,
 * attendance risk (< 75 %) with 7-day cooldown and leadership fallback, and
 * report card issuance without exposing PDF or grades.
 */
test('triggers notifications on term transitions, 7-day-throttled attendance risk and report card issuance', function () {
    $store = new InMemoryNotificationStore;
    $prefs = new InMemoryNotificationPreferencesRepository;
    $channel = new RecordingDeliveryChannel;
    $clock = new FixedClock(new DateTimeImmutable('2026-11-10 09:00:00'));
    $world = new FakeNotificationWorld;

    $world->staffByRole = [
        'Docente' => [['accountId' => 3, 'email' => 'docente@school.test', 'name' => 'Prof. Ana']],
        'Coordinador' => [['accountId' => 2, 'email' => 'coord@school.test', 'name' => 'Coord. Luis']],
        'Director' => [['accountId' => 1, 'email' => 'director@school.test', 'name' => 'Dir. Sofía']],
        'Administrador' => [],
    ];
    $world->students = [
        101 => ['id' => 101, 'fullName' => 'Sofía Rojas', 'identification' => 'V38000101'],
        102 => ['id' => 102, 'fullName' => 'Mateo Silva', 'identification' => 'V38000102'],
    ];
    $world->guardiansByStudent = [
        101 => [['accountId' => 10, 'email' => 'madre@family.test', 'name' => 'Ana Rojas', 'isLegal' => true]],
        102 => [['accountId' => 11, 'email' => 'padre@family.test', 'name' => 'Pedro Silva', 'isLegal' => true]],
    ];
    $world->coordinatorsByGrade = [
        'primaria_3' => [['accountId' => 2, 'email' => 'coord@school.test', 'name' => 'Coord. Luis']],
        // media_1 intentionally has no coordinator => falls back to Director (NOT-R03.2).
    ];
    $world->riskyStudents = [
        101 => ['termPercentage' => 68.5, 'annualPercentage' => 70.0],
        102 => ['termPercentage' => 60.0, 'annualPercentage' => 60.0],
    ];

    $dispatcher = new DispatchNotificationService($store, $prefs, $channel, $clock);
    $termHook = new NotifyOnTermTransition($world, $dispatcher);
    $attendanceHook = new NotifyOnAttendanceRisk($world, $world, $store, $dispatcher, $clock);
    $reportHook = new NotifyOnReportCardIssued($world, $dispatcher);

    // 1. Term close & reopen notify Teachers and Coordinators (NOT-R03.1).
    $termHook->onTermTransition(1, '2026-2027', 1, 'closed');
    expect($channel->sent)->toHaveCount(2)
        ->and($channel->sent[0]['category'])->toBe(NotificationCategory::Calendar->value)
        ->and($channel->sent[0]['title'])->toContain('Lapso 1 cerrado');

    $channel->sent = [];
    $termHook->onTermTransition(1, '2026-2027', 1, 'reopened');
    expect($channel->sent)->toHaveCount(2)
        ->and($channel->sent[0]['title'])->toContain('Lapso 1 reabierto');

    // 2. Attendance risk notifies grade Coordinator + Guardian on first hit (NOT-R03.2).
    $channel->sent = [];
    $attendanceHook->onSessionRecorded(1, 2, 10, 'primaria_3', [101]);
    expect(array_column($channel->sent, 'email'))->toBe(['coord@school.test', 'madre@family.test'])
        ->and($channel->sent[0]['body'])->toContain('68,5 %');

    // Re-recording attendance 3 days later does NOT duplicate alert (7-day cooldown, NOT-R03.3).
    $clock->now = new DateTimeImmutable('2026-11-13 09:00:00');
    $channel->sent = [];
    $attendanceHook->onSessionRecorded(1, 2, 10, 'primaria_3', [101]);
    expect($channel->sent)->toBeEmpty();

    // After 8 days (outside 7-day window), a new alert IS dispatched.
    $clock->now = new DateTimeImmutable('2026-11-18 10:00:00');
    $attendanceHook->onSessionRecorded(1, 2, 10, 'primaria_3', [101]);
    expect($channel->sent)->toHaveCount(2);

    // Grade without coordinator falls back to Director (NOT-R03.2).
    $channel->sent = [];
    $attendanceHook->onSessionRecorded(1, 2, 20, 'media_1', [102]);
    expect(array_column($channel->sent, 'email'))->toBe(['director@school.test', 'padre@family.test']);

    // 3. Report card issued notifies guardian with clean notice — no grades or PDF bytes (NOT-R02.4, R03.4).
    $channel->sent = [];
    $reportHook->onReportCardIssued(101, 1, 1, 'Lapso 1 (2026-2027)');
    expect($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]['email'])->toBe('madre@family.test')
        ->and($channel->sent[0]['category'])->toBe(NotificationCategory::ReportCard->value)
        ->and($channel->sent[0]['title'])->toContain('Boleta disponible')
        ->and($channel->sent[0]['body'])->not->toContain('%PDF')
        ->and($channel->sent[0]['body'])->not->toContain('18/20');
});
