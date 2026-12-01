<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $recipient_account_id
 * @property string $category
 * @property string $title
 * @property string $body
 * @property ?string $action_url
 * @property ?string $source_type
 * @property ?int $source_id
 * @property ?string $dedup_key
 * @property ?CarbonImmutable $read_at
 * @property CarbonImmutable $created_at
 */
final class NotificationModel extends Model
{
    protected $table = 'notifications';

    protected $guarded = ['id', 'institution_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recipient_account_id' => 'integer',
            'source_id' => 'integer',
            'read_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
