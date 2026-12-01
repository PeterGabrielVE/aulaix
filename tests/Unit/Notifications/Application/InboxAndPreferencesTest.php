<?php

declare(strict_types=1);

use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\Inbox\GetNotificationPreferencesQuery;
use AulaX\Notifications\Application\Inbox\ListInboxNotificationsQuery;
use AulaX\Notifications\Application\Inbox\MarkAllNotificationsReadHandler;
use AulaX\Notifications\Application\Inbox\MarkNotificationReadHandler;
use AulaX\Notifications\Application\Inbox\UnreadNotificationCountQuery;
use AulaX\Notifications\Application\Inbox\UpdateNotificationPreferencesHandler;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationNotFound;
use AulaX\Shared\Domain\AuthorizationDenied;
use Tests\Fixtures\Notifications\FakeNotificationPermissions;
use Tests\Fixtures\Notifications\FakeNotificationWorld;
use Tests\Fixtures\Notifications\InMemoryNotificationPreferencesRepository;
use Tests\Fixtures\Notifications\InMemoryNotificationStore;
use Tests\Fixtures\Notifications\RecordingDeliveryChannel;
use Tests\Fixtures\Shared\FixedClock;

/**
 * SPEC-019 NOT-R01.1 – R01.5, NOT-R02.1, R02.3, R06.5: inbox listing,
 * ownership enforcement, recipient deduplication, bulk inserts and email
 * preference rules.
 */
test('lists user inbox, enforces ownership, deduplicates recipients and honors email preferences', function () {
    $store = new InMemoryNotificationStore;
    $prefs = new InMemoryNotificationPreferencesRepository;
    $channel = new RecordingDeliveryChannel;
    $clock = new FixedClock(new DateTimeImmutable('2026-11-10 09:00:00'));
    $permissions = (new FakeNotificationPermissions)->asGuardian(10);
    $world = new FakeNotificationWorld;
    $access = new NotificationAccess($permissions, $world, $world);

    $dispatcher = new DispatchNotificationService($store, $prefs, $channel, $clock);
    $unreadCount = new UnreadNotificationCountQuery($store, $access);
    $listInbox = new ListInboxNotificationsQuery($store, $access);
    $markRead = new MarkNotificationReadHandler($store, $access, $clock);
    $markAllRead = new MarkAllNotificationsReadHandler($store, $access, $clock);
    $getPrefs = new GetNotificationPreferencesQuery($prefs, $access);
    $updatePrefs = new UpdateNotificationPreferencesHandler($prefs, $access);

    // Defaults: both email categories enabled.
    $defaults = $getPrefs();
    expect($defaults->emailAnnouncements)->toBeTrue()
        ->and($defaults->emailAcademic)->toBeTrue();

    // Guardian 10 opts out of announcement emails, keeps academic emails on.
    $updated = $updatePrefs(emailAnnouncements: false, emailAcademic: true);
    expect($updated->emailAnnouncements)->toBeFalse()
        ->and($updated->emailAcademic)->toBeTrue();

    // Dispatch an announcement with duplicate account 10 (two children) + matching email-only entry + email-only guardian 2 + account 11.
    $result = $dispatcher->dispatch(
        category: NotificationCategory::Announcement,
        title: 'Jornada escolar',
        body: 'Este viernes habrá acto cívico a las 8:00 a. m.',
        actionUrl: '/notificaciones',
        recipients: [
            ['accountId' => 10, 'email' => 'ana@example.com', 'name' => 'Ana Pérez'],
            ['accountId' => 10, 'email' => 'ANA@example.com', 'name' => 'Ana Pérez'],
            ['accountId' => null, 'email' => 'ana@example.com', 'name' => 'Ana (duplicado sin cuenta)'],
            ['accountId' => null, 'email' => 'sin-cuenta@example.com', 'name' => 'Luis Gómez'],
            ['accountId' => null, 'email' => 'SIN-CUENTA@example.com', 'name' => 'Luis Gómez'],
            ['accountId' => 11, 'email' => 'carlos@example.com', 'name' => 'Carlos Díaz'],
        ],
    );

    expect($result->uniqueRecipients)->toBe(3)
        ->and($result->accountRecipients)->toBe(2)
        ->and($result->emailsQueued)->toBe(2) // account 10 opted out; account 11 + email-only Luis received email.
        ->and($store->bulkInsertCalls)->toBe(1)
        ->and(array_column($channel->sent, 'email'))->toBe(['carlos@example.com', 'sin-cuenta@example.com']);

    // Formal summons ALWAYS queues email even when both email preferences are disabled.
    $updatePrefs(emailAnnouncements: false, emailAcademic: false);
    $channel->sent = [];
    $clock->now = new DateTimeImmutable('2026-11-10 09:05:00');
    $dispatcher->dispatch(
        category: NotificationCategory::Summons,
        title: 'Nueva citación escolar',
        body: 'Se le cita el 15/11/2026 en Coordinación.',
        actionUrl: '/citaciones',
        recipients: [['accountId' => 10, 'email' => 'ana@example.com', 'name' => 'Ana Pérez']],
    );
    expect($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]['email'])->toBe('ana@example.com');

    // Academic notice skips email when emailAcademic is disabled, but still populates internal inbox.
    $channel->sent = [];
    $clock->now = new DateTimeImmutable('2026-11-10 09:10:00');
    $dispatcher->dispatch(
        category: NotificationCategory::ReportCard,
        title: 'Boleta disponible',
        body: 'Disponible la boleta del 1.er lapso.',
        actionUrl: '/notificaciones',
        recipients: [['accountId' => 10, 'email' => 'ana@example.com', 'name' => 'Ana Pérez']],
    );
    expect($channel->sent)->toBeEmpty();

    // Inbox count and newest-first ordering for account 10.
    expect($unreadCount())->toBe(3);
    $page = $listInbox(onlyUnread: false, page: 1);
    expect($page->total)->toBe(3)
        ->and($page->unreadCount)->toBe(3)
        ->and($page->items[0]['title'])->toBe('Boleta disponible')
        ->and($page->items[2]['title'])->toBe('Jornada escolar');

    // Ownership enforcement: account 10 cannot mark account 11's notification as read (NOT-R01.4).
    $otherNotificationId = null;

    foreach ($store->notifications as $id => $msg) {
        if ($msg->recipientAccountId() === 11) {
            $otherNotificationId = $id;
            break;
        }
    }

    expect(fn () => $markRead((int) $otherNotificationId))->toThrow(AuthorizationDenied::class)
        ->and(fn () => $markRead(9999))->toThrow(NotificationNotFound::class);

    // Mark one own notification as read and verify onlyUnread filter + idempotent markAllRead.
    $markRead($page->items[0]['id']);
    expect($unreadCount())->toBe(2)
        ->and($listInbox(onlyUnread: true)->total)->toBe(2);

    expect($markAllRead())->toBe(2)
        ->and($unreadCount())->toBe(0)
        ->and($markAllRead())->toBe(0);
});
