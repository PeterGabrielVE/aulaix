<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent record for `attendance_records` (under PostgreSQL RLS, S-01).
 *
 * @property int $id
 * @property int $institution_id
 * @property int $attendance_session_id
 * @property int $student_id
 * @property string $status
 * @property ?string $note
 * @property ?int $justified_by
 * @property ?CarbonImmutable $justified_at
 */
final class AttendanceRecordModel extends Model
{
    protected $table = 'attendance_records';

    protected $guarded = ['id', 'institution_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance_session_id' => 'integer',
            'student_id' => 'integer',
            'justified_by' => 'integer',
            'justified_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AttendanceSessionModel, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSessionModel::class, 'attendance_session_id');
    }
}
