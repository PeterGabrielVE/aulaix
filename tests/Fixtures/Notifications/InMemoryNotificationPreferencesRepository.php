<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use AulaX\Notifications\Domain\NotificationPreferences;
use AulaX\Notifications\Domain\NotificationPreferencesRepository;

final class InMemoryNotificationPreferencesRepository implements NotificationPreferencesRepository
{
    /** @var array<int, NotificationPreferences> */
    public array $preferences = [];

    public function forAccount(int $accountId): NotificationPreferences
    {
        return $this->preferences[$accountId] ?? NotificationPreferences::defaultsFor($accountId);
    }

    public function forAccounts(array $accountIds): array
    {
        $result = [];

        foreach ($accountIds as $id) {
            $result[$id] = $this->forAccount($id);
        }

        return $result;
    }

    public function save(NotificationPreferences $preferences): void
    {
        $this->preferences[$preferences->accountId] = $preferences;
    }
}
