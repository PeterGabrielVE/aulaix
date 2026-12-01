<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use AulaX\Notifications\Domain\NotificationPreferences;
use AulaX\Notifications\Domain\NotificationPreferencesRepository;

final readonly class EloquentNotificationPreferencesRepository implements NotificationPreferencesRepository
{
    public function forAccount(int $accountId): NotificationPreferences
    {
        $model = NotificationPreferenceModel::query()
            ->where('account_id', $accountId)
            ->first();

        if ($model === null) {
            return NotificationPreferences::defaultsFor($accountId);
        }

        return new NotificationPreferences(
            accountId: (int) $model->account_id,
            emailAnnouncements: (bool) $model->email_announcements,
            emailAcademic: (bool) $model->email_academic,
        );
    }

    public function forAccounts(array $accountIds): array
    {
        $ids = array_values(array_unique(array_filter($accountIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $stored = NotificationPreferenceModel::query()
            ->whereIn('account_id', $ids)
            ->get()
            ->keyBy('account_id');

        $result = [];

        foreach ($ids as $accountId) {
            $model = $stored->get($accountId);
            $result[$accountId] = $model === null
                ? NotificationPreferences::defaultsFor($accountId)
                : new NotificationPreferences(
                    accountId: $accountId,
                    emailAnnouncements: (bool) $model->email_announcements,
                    emailAcademic: (bool) $model->email_academic,
                );
        }

        return $result;
    }

    public function save(NotificationPreferences $preferences): void
    {
        $model = NotificationPreferenceModel::query()
            ->where('account_id', $preferences->accountId)
            ->first() ?? new NotificationPreferenceModel;

        $model->fill([
            'account_id' => $preferences->accountId,
            'email_announcements' => $preferences->emailAnnouncements,
            'email_academic' => $preferences->emailAcademic,
        ]);
        $model->save();
    }
}
