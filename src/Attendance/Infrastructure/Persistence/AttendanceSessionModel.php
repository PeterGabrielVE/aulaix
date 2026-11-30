<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Eloquent record for `attendance_sessions` (under PostgreSQL RLS, S-01).
 *
 * @property int $id
 * @property int $institution_id
 * @property int $school_year_id
 * @property int $term
 * @property int $section_id
 * @property ?int $subject_id
 * @property CarbonImmutable $occurred_on
 * @property int $recorded_by
 * @property int $updated_by
 * @property ?string $closed_term_correction_reason
 * @property Collection<int, AttendanceRecordModel> $records
 */
final class AttendanceSessionModel extends Model
{
    protected $table = 'attendance_sessions';

    protected $guarded = ['id', 'institution_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'school_year_id' => 'integer',
            'term' => 'integer',
            'section_id' => 'integer',
            'subject_id' => 'integer',
            'occurred_on' => 'immutable_date',
            'recorded_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return HasMany<AttendanceRecordModel, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecordModel::class, 'attendance_session_id');
    }
}
