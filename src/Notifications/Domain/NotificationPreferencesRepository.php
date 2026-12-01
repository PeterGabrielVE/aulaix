<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

interface NotificationPreferencesRepository
{
    public function forAccount(int $accountId): NotificationPreferences;

    /**
     * @param  list<int>  $accountIds
     * @return array<int, NotificationPreferences>
     */
    public function forAccounts(array $accountIds): array;

    public function save(NotificationPreferences $preferences): void;
}
