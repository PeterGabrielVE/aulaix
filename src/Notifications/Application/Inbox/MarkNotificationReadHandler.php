<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Domain\NotificationId;
use AulaX\Notifications\Domain\NotificationNotFound;
use AulaX\Notifications\Domain\NotificationRepository;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\Clock;

/**
 * Marks a single inbox notification as read, strictly verifying ownership
 * (SPEC-019 NOT-R01.3, R01.4).
 */
final readonly class MarkNotificationReadHandler
{
    public function __construct(
        private NotificationRepository $notifications,
        private NotificationAccess $access,
        private Clock $clock,
    ) {}

    /**
     * @throws AuthorizationDenied
     * @throws NotificationNotFound
     */
    public function __invoke(int $notificationId): void
    {
        $accountId = $this->access->requireAccountId();
        $message = $this->notifications->findById(NotificationId::fromInt($notificationId));

        if ($message === null) {
            throw NotificationNotFound::notification();
        }

        if (! $message->isOwnedBy($accountId)) {
            throw new AuthorizationDenied('No tienes permiso para modificar esta notificación.');
        }

        $message->markRead($this->clock->now());
        $this->notifications->save($message);
    }
}
