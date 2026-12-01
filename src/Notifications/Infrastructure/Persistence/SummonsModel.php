<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $institution_id
 * @property int $student_id
 * @property int $school_year_id
 * @property int $section_id
 * @property string $grade_code
 * @property int $created_by
 * @property CarbonImmutable $scheduled_at
 * @property string $location
 * @property string $reason_category
 * @property string $detail
 * @property string $status
 * @property ?CarbonImmutable $reschedule_requested_at
 * @property ?string $reschedule_request_note
 * @property ?int $reschedule_requested_by
 * @property ?CarbonImmutable $confirmed_at
 * @property ?int $confirmed_by
 * @property ?CarbonImmutable $closed_at
 * @property ?int $closed_by
 * @property ?string $outcome_notes
 * @property ?string $cancel_reason
 */
final class SummonsModel extends Model
{
    protected $table = 'summons';

    protected $guarded = ['id', 'institution_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'school_year_id' => 'integer',
            'section_id' => 'integer',
            'created_by' => 'integer',
            'scheduled_at' => 'immutable_datetime',
            'reschedule_requested_at' => 'immutable_datetime',
            'reschedule_requested_by' => 'integer',
            'confirmed_at' => 'immutable_datetime',
            'confirmed_by' => 'integer',
            'closed_at' => 'immutable_datetime',
            'closed_by' => 'integer',
        ];
    }
}
