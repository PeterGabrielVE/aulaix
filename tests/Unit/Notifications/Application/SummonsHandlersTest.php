<?php

declare(strict_types=1);

use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\Summons\CancelSummonsCommand;
use AulaX\Notifications\Application\Summons\CancelSummonsHandler;
use AulaX\Notifications\Application\Summons\CloseSummonsCommand;
use AulaX\Notifications\Application\Summons\CloseSummonsHandler;
use AulaX\Notifications\Application\Summons\ConfirmSummonsHandler;
use AulaX\Notifications\Application\Summons\CreateSummonsCommand;
use AulaX\Notifications\Application\Summons\CreateSummonsHandler;
use AulaX\Notifications\Application\Summons\ListSummonsQuery;
use AulaX\Notifications\Application\Summons\RequestSummonsRescheduleCommand;
use AulaX\Notifications\Application\Summons\RequestSummonsRescheduleHandler;
use AulaX\Notifications\Application\Summons\RescheduleSummonsCommand;
use AulaX\Notifications\Application\Summons\RescheduleSummonsHandler;
use AulaX\Notifications\Domain\SummonsStatus;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use Tests\Fixtures\Audit\RecordingAuditTrail;
use Tests\Fixtures\Notifications\FakeNotificationPermissions;
use Tests\Fixtures\Notifications\FakeNotificationWorld;
use Tests\Fixtures\Notifications\InMemoryNotificationPreferencesRepository;
use Tests\Fixtures\Notifications\InMemoryNotificationStore;
use Tests\Fixtures\Notifications\InMemorySummonsRepository;
use Tests\Fixtures\Notifications\RecordingDeliveryChannel;
use Tests\Fixtures\Shared\FixedClock;
use Tests\Fixtures\Shared\InlineTransactionManager;

/**
 * SPEC-019 NOT-R04.1 – R04.5, NOT-R05.1 – R05.5, NOT-R07.3: full summons
 * lifecycle across teacher/coordinator/director scope and guardian responses,
 * legal guardian validation, immutable final states and transactional audit.
 */
test('runs full summons lifecycle across staff scope and guardian responses with audit trail', function () {
    $store = new InMemoryNotificationStore;
    $prefs = new InMemoryNotificationPreferencesRepository;
    $summonsRepo = new InMemorySummonsRepository;
    $channel = new RecordingDeliveryChannel;
    $clock = new FixedClock(new DateTimeImmutable('2026-11-10 08:00:00'));
    $transactions = new InlineTransactionManager;
    $audit = new RecordingAuditTrail($transactions);
    $permissions = new FakeNotificationPermissions;
    $world = new FakeNotificationWorld;

    $world->sections = [
        ['id' => 10, 'gradeCode' => 'P1', 'gradeName' => '1.er grado', 'level' => 'primaria', 'letter' => 'A'],
        ['id' => 20, 'gradeCode' => 'M1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'B'],
    ];
    $world->studentPlacements = [
        101 => ['schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'P1', 'level' => 'primaria'],
        102 => ['schoolYearId' => 1, 'sectionId' => 20, 'gradeCode' => 'M1', 'level' => 'media_general'],
        103 => ['schoolYearId' => 1, 'sectionId' => 10, 'gradeCode' => 'P1', 'level' => 'primaria'],
    ];
    $world->students = [
        101 => ['id' => 101, 'fullName' => 'Sofía Rojas', 'identification' => 'V38000101'],
        102 => ['id' => 102, 'fullName' => 'Mateo Silva', 'identification' => 'V38000102'],
        103 => ['id' => 103, 'fullName' => 'Diego Luna', 'identification' => 'V38000103'],
    ];
    $world->teacherSectionsByAccount = [3 => [10]];
    $world->coordinatedGradesByAccount = [2 => ['P1']];
    $world->staffByAccountId = [
        3 => ['accountId' => 3, 'email' => 'docente@school.test', 'name' => 'Prof. Elena'],
        2 => ['accountId' => 2, 'email' => 'coord@school.test', 'name' => 'Coord. Luis'],
    ];
    $world->guardiansByStudent = [
        101 => [
            ['accountId' => 10, 'email' => 'madre@family.test', 'name' => 'Ana Rojas', 'isLegal' => true],
            ['accountId' => 12, 'email' => 'tio@family.test', 'name' => 'Tío Emergencia', 'isLegal' => false],
        ],
        102 => [
            ['accountId' => 11, 'email' => 'padre@family.test', 'name' => 'Pedro Silva', 'isLegal' => true],
        ],
        103 => [
            // Only non-legal guardian => cannot create summons (NOT-R04.4).
            ['accountId' => 13, 'email' => 'vecino@family.test', 'name' => 'Contacto', 'isLegal' => false],
        ],
    ];
    $world->representedStudentsByAccount = [
        10 => [101],
        11 => [102],
    ];

    $access = new NotificationAccess($permissions, $world, $world);
    $dispatcher = new DispatchNotificationService($store, $prefs, $channel, $clock);

    $create = new CreateSummonsHandler($summonsRepo, $world, $world, $access, $dispatcher, $audit, $transactions, $clock);
    $reschedule = new RescheduleSummonsHandler($summonsRepo, $world, $access, $dispatcher, $audit, $transactions, $clock);
    $confirm = new ConfirmSummonsHandler($summonsRepo, $world, $access, $dispatcher, $transactions, $clock);
    $requestReschedule = new RequestSummonsRescheduleHandler($summonsRepo, $world, $access, $dispatcher, $transactions, $clock);
    $close = new CloseSummonsHandler($summonsRepo, $access, $audit, $transactions, $clock);
    $cancel = new CancelSummonsHandler($summonsRepo, $world, $access, $dispatcher, $audit, $transactions, $clock);
    $list = new ListSummonsQuery($summonsRepo, $world, $world, $access);

    // 1. Teacher in section 10 cannot summon student 102 (section 20) and cannot summon student 103 without legal guardian.
    $permissions->asTeacher(3);
    expect(fn () => $create(new CreateSummonsCommand(
        studentId: 102,
        scheduledAt: new DateTimeImmutable('2026-11-12 09:00:00'),
        location: 'Aula 2',
        reasonCategory: 'academic',
        detail: 'Seguimiento.',
    )))->toThrow(AuthorizationDenied::class);

    expect(fn () => $create(new CreateSummonsCommand(
        studentId: 103,
        scheduledAt: new DateTimeImmutable('2026-11-12 09:00:00'),
        location: 'Aula 1',
        reasonCategory: 'academic',
        detail: 'Sin representante legal.',
    )))->toThrow(BusinessRuleViolation::class);

    // 2. Teacher creates summons for student 101 => only legal guardian (account 10) receives inbox + email.
    $summonsId = $create(new CreateSummonsCommand(
        studentId: 101,
        scheduledAt: new DateTimeImmutable('2026-11-12 09:00:00'),
        location: 'Coordinación de Primaria',
        reasonCategory: 'attendance',
        detail: 'Revisión de inasistencias recientes.',
    ));
    expect($summonsRepo->summons[$summonsId->value]->status())->toBe(SummonsStatus::Pending)
        ->and($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]['email'])->toBe('madre@family.test')
        ->and($audit->types())->toBe(['notifications.summons.created'])
        ->and($audit->recorded[0]['inTransaction'])->toBeTrue();

    // 3. Unrelated guardian (11) cannot see or respond to student 101's summons (NOT-R05.2).
    $permissions->asGuardian(11);
    expect($list()->items)->toBeEmpty()
        ->and(fn () => $confirm($summonsId->value))->toThrow(AuthorizationDenied::class);

    // 4. Legal guardian (10) requests reschedule => notifies issuing teacher (account 3).
    $permissions->asGuardian(10);
    $board = $list();
    expect($board->items)->toHaveCount(1)
        ->and($board->items[0]['canRespond'])->toBeTrue()
        ->and($board->items[0]['canManage'])->toBeFalse();

    $channel->sent = [];
    $requestReschedule(new RequestSummonsRescheduleCommand($summonsId->value, 'Trabajo en la mañana, ¿puede ser el viernes a las 2:00 p. m.?'));
    expect($summonsRepo->summons[$summonsId->value]->rescheduleRequestNote())->toContain('viernes')
        ->and($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]['email'])->toBe('docente@school.test');

    // 5. Coordinator of P1 reschedules => returns to pending, clears request note, audits and notifies legal guardian.
    $permissions->asCoordinator(2);
    $channel->sent = [];
    $reschedule(new RescheduleSummonsCommand(
        summonsId: $summonsId->value,
        newScheduledAt: new DateTimeImmutable('2026-11-14 14:00:00'),
        newLocation: 'Sala de Reuniones',
        reason: 'Ajustado a disponibilidad de la representante.',
    ));
    expect($summonsRepo->summons[$summonsId->value]->rescheduleRequestNote())->toBeNull()
        ->and($summonsRepo->summons[$summonsId->value]->location())->toBe('Sala de Reuniones')
        ->and($channel->sent[0]['email'])->toBe('madre@family.test')
        ->and($audit->types())->toBe(['notifications.summons.created', 'notifications.summons.rescheduled']);

    // 6. Guardian 10 confirms attendance => notifies teacher (3).
    $permissions->asGuardian(10);
    $channel->sent = [];
    $confirm($summonsId->value);
    expect($summonsRepo->summons[$summonsId->value]->status())->toBe(SummonsStatus::Confirmed)
        ->and($channel->sent[0]['email'])->toBe('docente@school.test');

    // 7. Teacher closes as attended with notes => audited; further mutations rejected (NOT-R05.5).
    $permissions->asTeacher(3);
    $close(new CloseSummonsCommand($summonsId->value, 'attended', 'Se acordó plan de seguimiento semanal.'));
    expect($summonsRepo->summons[$summonsId->value]->status())->toBe(SummonsStatus::Attended)
        ->and($summonsRepo->summons[$summonsId->value]->outcomeNotes())->toBe('Se acordó plan de seguimiento semanal.')
        ->and($audit->types())->toBe(['notifications.summons.created', 'notifications.summons.rescheduled', 'notifications.summons.closed'])
        ->and(fn () => $cancel(new CancelSummonsCommand($summonsId->value, 'Tarde')))->toThrow(BusinessRuleViolation::class);

    // 8. Director creates and cancels a summons for student 102 => notifies legal guardian 11 and audits.
    $permissions->asDirector(1);
    $secondId = $create(new CreateSummonsCommand(
        studentId: 102,
        scheduledAt: new DateTimeImmutable('2026-11-15 10:00:00'),
        location: 'Dirección',
        reasonCategory: 'conduct',
        detail: 'Conversación preventiva.',
    ));
    $channel->sent = [];
    $cancel(new CancelSummonsCommand($secondId->value, 'Resuelto en entrevista previa.'));
    expect($summonsRepo->summons[$secondId->value]->status())->toBe(SummonsStatus::Cancelled)
        ->and($channel->sent[0]['email'])->toBe('padre@family.test')
        ->and($audit->types())->toContain('notifications.summons.cancelled');
});
