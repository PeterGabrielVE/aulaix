<?php

declare(strict_types=1);

use AulaX\Notifications\Application\Announcements\ListAnnouncementsQuery;
use AulaX\Notifications\Application\Announcements\SendAnnouncementCommand;
use AulaX\Notifications\Application\Announcements\SendAnnouncementHandler;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\Inbox\MarkNotificationReadHandler;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Shared\Domain\AuthorizationDenied;
use Tests\Fixtures\Audit\RecordingAuditTrail;
use Tests\Fixtures\Notifications\FakeNotificationPermissions;
use Tests\Fixtures\Notifications\FakeNotificationWorld;
use Tests\Fixtures\Notifications\InMemoryAnnouncementRepository;
use Tests\Fixtures\Notifications\InMemoryNotificationPreferencesRepository;
use Tests\Fixtures\Notifications\InMemoryNotificationStore;
use Tests\Fixtures\Notifications\RecordingDeliveryChannel;
use Tests\Fixtures\Shared\FixedClock;
use Tests\Fixtures\Shared\InlineTransactionManager;

/**
 * SPEC-019 NOT-R06.1 – R06.5, NOT-R07.3: immutable announcements within role
 * scope, deduplication of recipients, single audit entry and read counts.
 */
test('sends immutable announcements within role scope, deduplicates recipients and tracks read counts', function () {
    $store = new InMemoryNotificationStore;
    $prefs = new InMemoryNotificationPreferencesRepository;
    $announcements = new InMemoryAnnouncementRepository;
    $channel = new RecordingDeliveryChannel;
    $clock = new FixedClock(new DateTimeImmutable('2026-11-10 10:00:00'));
    $transactions = new InlineTransactionManager;
    $audit = new RecordingAuditTrail($transactions);
    $permissions = new FakeNotificationPermissions;
    $world = new FakeNotificationWorld;

    $world->sections = [
        ['id' => 10, 'gradeCode' => 'P1', 'gradeName' => '1.er grado', 'level' => 'primaria', 'letter' => 'A'],
        ['id' => 20, 'gradeCode' => 'M1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'A'],
    ];
    $world->coordinatedGradesByAccount = [2 => ['P1']];
    $world->staffByAccountId = [
        1 => ['accountId' => 1, 'email' => 'director@school.test', 'name' => 'Dir. Sofía'],
        2 => ['accountId' => 2, 'email' => 'coord@school.test', 'name' => 'Coord. Luis'],
    ];
    // Duplicate guardian (two siblings in P1) + email-only guardian + teacher.
    $world->announcementRecipients = [
        'grade:-:P1:-:both' => [
            ['accountId' => 10, 'email' => 'mama@family.test', 'name' => 'Ana'],
            ['accountId' => 10, 'email' => 'mama@family.test', 'name' => 'Ana'],
            ['accountId' => null, 'email' => 'abuela@family.test', 'name' => 'Carmen'],
            ['accountId' => 3, 'email' => 'profe@school.test', 'name' => 'Prof. Pedro'],
        ],
        'institution:-:-:-:both' => [
            ['accountId' => 10, 'email' => 'mama@family.test', 'name' => 'Ana'],
        ],
    ];

    $access = new NotificationAccess($permissions, $world, $world);
    $dispatcher = new DispatchNotificationService($store, $prefs, $channel, $clock);
    $send = new SendAnnouncementHandler($announcements, $world, $world, $access, $dispatcher, $audit, $transactions, $clock);
    $list = new ListAnnouncementsQuery($announcements, $store, $world, $world, $access);
    $markRead = new MarkNotificationReadHandler($store, $access, $clock);

    // 1. Coordinator cannot send to whole institution or uncoordinated grade M1 (NOT-R06.2).
    $permissions->asCoordinator(2);
    expect(fn () => $send(new SendAnnouncementCommand(
        title: 'Circular general',
        body: 'No autorizado.',
        audienceType: 'institution',
        targetRoles: 'both',
    )))->toThrow(AuthorizationDenied::class);

    expect(fn () => $send(new SendAnnouncementCommand(
        title: 'Aviso Media',
        body: 'Grado ajeno.',
        audienceType: 'grade',
        targetRoles: 'guardians',
        audienceGrade: 'M1',
    )))->toThrow(AuthorizationDenied::class);

    // 2. Coordinator sends to coordinated grade P1 => deduplicated (3 unique, 2 accounts, 3 emails), single audit row.
    $announcementId = $send(new SendAnnouncementCommand(
        title: 'Reunión de 1.er grado',
        body: 'Los esperamos el jueves a las 8:30 a. m. en el salón múltiple.',
        audienceType: 'grade',
        targetRoles: 'both',
        audienceGrade: 'P1',
    ));

    expect($announcements->announcements[$announcementId->value]->recipientCount)->toBe(3)
        ->and($announcements->announcements[$announcementId->value]->accountRecipientCount)->toBe(2)
        ->and($channel->sent)->toHaveCount(3)
        ->and($store->bulkInsertCalls)->toBe(1)
        ->and($audit->types())->toBe(['notifications.announcement.sent'])
        ->and($audit->recorded[0]['inTransaction'])->toBeTrue();

    // 3. Director sends an institution-wide announcement.
    $permissions->asDirector(1);
    $clock->now = new DateTimeImmutable('2026-11-10 11:00:00');
    $send(new SendAnnouncementCommand(
        title: 'Inicio de actividades especiales',
        body: 'Recordamos traer el uniforme de gala.',
        audienceType: 'institution',
        targetRoles: 'both',
    ));

    // 4. Account 10 marks P1 announcement as read => read count increments to 1 of 2 accounts (NOT-R06.3).
    $permissions->asGuardian(10);
    $p1NotificationId = null;

    foreach ($store->notifications as $id => $msg) {
        if ($msg->recipientAccountId() === 10 && $msg->sourceId() === $announcementId->value) {
            $p1NotificationId = $id;
            break;
        }
    }
    $markRead((int) $p1NotificationId);

    // Coordinator only sees announcements in coordinated grades (P1), not the institution-wide one.
    $permissions->asCoordinator(2);
    $coordList = $list();
    expect($coordList->canTargetInstitutionWide)->toBeFalse()
        ->and($coordList->items)->toHaveCount(1)
        ->and($coordList->items[0]['id'])->toBe($announcementId->value)
        ->and($coordList->items[0]['recipientCount'])->toBe(3)
        ->and($coordList->items[0]['accountRecipientCount'])->toBe(2)
        ->and($coordList->items[0]['readCount'])->toBe(1);

    // Director sees all 2 announcements and can target institution-wide.
    $permissions->asDirector(1);
    $dirList = $list();
    expect($dirList->canTargetInstitutionWide)->toBeTrue()
        ->and($dirList->items)->toHaveCount(2);
});
