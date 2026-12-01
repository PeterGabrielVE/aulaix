<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $account_id
 * @property bool $email_announcements
 * @property bool $email_academic
 */
final class NotificationPreferenceModel extends Model
{
    protected $table = 'notification_preferences';

    protected $guarded = ['id', 'institution_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
            'email_announcements' => 'boolean',
            'email_academic' => 'boolean',
        ];
    }
}
