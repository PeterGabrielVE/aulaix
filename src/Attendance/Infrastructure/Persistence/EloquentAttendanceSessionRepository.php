<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure\Persistence;

use AulaX\Attendance\Domain\AttendanceRecordId;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionId;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\DateRange;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent implementation of AttendanceSessionRepository using row locks on
 * updates and a single bulk upsert for student entries (ASI-NF01, ADR 0016).
 */
final readonly class EloquentAttendanceSessionRepository implements AttendanceSessionRepository
{
    public function findById(AttendanceSessionId $id): ?AttendanceSession
    {
        $model = AttendanceSessionModel::query()
            ->with('records')
            ->find($id->value);

        return $model === null ? null : AttendanceSessionMapper::toDomain($model);
    }

    public function findByKey(
        int $sectionId,
        ?int $subjectId,
        DateTimeImmutable $occurredOn,
        bool $forUpdate = false,
    ): ?AttendanceSession {
        $query = AttendanceSessionModel::query()
            ->where('section_id', $sectionId)
            ->whereDate('occurred_on', $occurredOn->format('Y-m-d'));

        if ($subjectId === null) {
            $query->whereNull('subject_id');
        } else {
            $query->where('subject_id', $subjectId);
        }

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $model = $query->first();

        if ($model === null) {
            return null;
        }

        $model->load('records');

        return AttendanceSessionMapper::toDomain($model);
    }

    public function findByRecordId(AttendanceRecordId $recordId, bool $forUpdate = false): ?array
    {
        $record = AttendanceRecordModel::query()->find($recordId->value);

        if ($record === null) {
            return null;
        }

        $query = AttendanceSessionModel::query()->whereKey($record->attendance_session_id);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $session = $query->first();

        if ($session === null) {
            return null;
        }

        $session->load('records');

        return [
            'session' => AttendanceSessionMapper::toDomain($session),
            'studentId' => (int) $record->student_id,
        ];
    }

    public function findForStudentInRange(
        int $schoolYearId,
        int $studentId,
        DateRange $range,
        bool $forUpdate = false,
    ): array {
        $query = AttendanceSessionModel::query()
            ->where('school_year_id', $schoolYearId)
            ->whereDate('occurred_on', '>=', $range->fromDate())
            ->whereDate('occurred_on', '<=', $range->toDate())
            ->whereExists(function ($sub) use ($studentId) {
                $sub->selectRaw('1')
                    ->from('attendance_records')
                    ->whereColumn('attendance_records.attendance_session_id', 'attendance_sessions.id')
                    ->where('attendance_records.student_id', $studentId);
            })
            ->orderBy('occurred_on')
            ->orderBy('id');

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $models = $query->get();
        $models->load('records');

        return $models
            ->map(fn (AttendanceSessionModel $model) => AttendanceSessionMapper::toDomain($model))
            ->values()
            ->all();
    }

    public function save(AttendanceSession $session): AttendanceSession
    {
        $model = $session->id() === null
            ? new AttendanceSessionModel
            : (AttendanceSessionModel::query()->find($session->id()->value) ?? new AttendanceSessionModel);

        $model->fill([
            'school_year_id' => $session->schoolYearId(),
            'term' => $session->term(),
            'section_id' => $session->sectionId(),
            'subject_id' => $session->subjectId(),
            'occurred_on' => $session->occurredOnDate(),
            'recorded_by' => $session->recordedBy(),
            'updated_by' => $session->updatedBy(),
            'closed_term_correction_reason' => $session->closedTermCorrectionReason()?->value,
        ]);
        $model->save();

        // Refresh only when newly inserted so institution_id (from Postgres
        // RLS default) is available for the bulk upsert below.
        if ($model->institution_id === null) {
            $model->refresh();
        }

        $now = now()->toDateTimeString();
        $rows = [];

        foreach ($session->entries() as $entry) {
            $rows[] = [
                'institution_id' => (int) $model->institution_id,
                'attendance_session_id' => (int) $model->id,
                'student_id' => $entry->studentId,
                'status' => $entry->status->value,
                'note' => $entry->note->value,
                'justified_by' => $entry->justifiedBy,
                'justified_at' => $entry->justifiedAt?->format('Y-m-d H:i:s'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('attendance_records')->upsert(
                $rows,
                ['institution_id', 'attendance_session_id', 'student_id'],
                ['status', 'note', 'justified_by', 'justified_at', 'updated_at'],
            );
        }

        $model->load('records');

        return AttendanceSessionMapper::toDomain($model);
    }
}
