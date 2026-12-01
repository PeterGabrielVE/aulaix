<?php

namespace App\Http\Controllers;

use App\Http\Requests\Notifications\UpdateNotificationPreferencesRequest;
use AulaX\Notifications\Application\Inbox\GetNotificationPreferencesQuery;
use AulaX\Notifications\Application\Inbox\ListInboxNotificationsQuery;
use AulaX\Notifications\Application\Inbox\MarkAllNotificationsReadHandler;
use AulaX\Notifications\Application\Inbox\MarkNotificationReadHandler;
use AulaX\Notifications\Application\Inbox\UpdateNotificationPreferencesHandler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HTTP adapter for the internal notification inbox and email preferences
 * (SPEC-019 NOT-R01, NOT-R02.3).
 */
class NotificationController extends Controller
{
    public function index(
        Request $request,
        ListInboxNotificationsQuery $listInbox,
        GetNotificationPreferencesQuery $getPreferences,
    ): Response {
        $onlyUnread = $request->boolean('unread');
        $page = max(1, (int) $request->integer('page', 1));

        $inbox = $listInbox($onlyUnread, $page);
        $preferences = $getPreferences();

        return Inertia::render('Notifications/Index', [
            'inbox' => [
                'items' => $inbox->items,
                'total' => $inbox->total,
                'page' => $inbox->page,
                'perPage' => $inbox->perPage,
                'lastPage' => $inbox->lastPage,
                'unreadCount' => $inbox->unreadCount,
                'onlyUnread' => $inbox->onlyUnread,
            ],
            'preferences' => [
                'emailAnnouncements' => $preferences->emailAnnouncements,
                'emailAcademic' => $preferences->emailAcademic,
            ],
        ]);
    }

    public function markRead(int $notification, MarkNotificationReadHandler $handler): RedirectResponse
    {
        $handler($notification);

        return back()->with('success', 'Notificación marcada como leída.');
    }

    public function markAllRead(MarkAllNotificationsReadHandler $handler): RedirectResponse
    {
        $handler();

        return back()->with('success', 'Todas las notificaciones fueron marcadas como leídas.');
    }

    public function updatePreferences(
        UpdateNotificationPreferencesRequest $request,
        UpdateNotificationPreferencesHandler $handler,
    ): RedirectResponse {
        $data = $request->validated();

        $handler(
            emailAnnouncements: (bool) $data['email_announcements'],
            emailAcademic: (bool) $data['email_academic'],
        );

        return back()->with('success', 'Preferencias de correo actualizadas.');
    }
}
