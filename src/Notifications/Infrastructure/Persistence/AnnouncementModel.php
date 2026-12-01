<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $author_account_id
 * @property string $title
 * @property string $body
 * @property string $audience_type
 * @property ?string $audience_level
 * @property ?string $audience_grade
 * @property ?int $audience_section_id
 * @property string $target_roles
 * @property int $recipient_count
 * @property int $account_recipient_count
 * @property CarbonImmutable $sent_at
 */
final class AnnouncementModel extends Model
{
    protected $table = 'announcements';

    protected $guarded = ['id', 'institution_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'author_account_id' => 'integer',
            'audience_section_id' => 'integer',
            'recipient_count' => 'integer',
            'account_recipient_count' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
