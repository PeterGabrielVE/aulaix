<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure\Persistence;

use AulaX\Attendance\Domain\AttendanceEntry;
use AulaX\Attendance\Domain\AttendanceNote;
use AulaX\Attendance\Domain\AttendanceRecordId;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionId;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Attendance\Domain\CorrectionReason;
use DateTimeImmutable;

final class AttendanceSessionMapper
{
    public static function toDomain(AttendanceSessionModel $model): AttendanceSession
    {
        $entries = [];

        foreach ($model->records as $record) {
            $entries[] = AttendanceEntry::reconstitute(
                id: AttendanceRecordId::fromInt((int) $record->id),
                studentId: (int) $record->student_id,
                status: AttendanceStatus::from($record->status),
                note: AttendanceNote::reconstitute($record->note),
                justifiedBy: $record->justified_by !== null ? (int) $record->justified_by : null,
                justifiedAt: $record->justified_at !== null
                    ? new DateTimeImmutable($record->justified_at->toIso8601String())
                    : null,
            );
        }

        return AttendanceSession::reconstitute(
            id: AttendanceSessionId::fromInt((int) $model->id),
            schoolYearId: (int) $model->school_year_id,
            term: (int) $model->term,
            sectionId: (int) $model->section_id,
            subjectId: $model->subject_id !== null ? (int) $model->subject_id : null,
            occurredOn: new DateTimeImmutable($model->occurred_on->format('Y-m-d')),
            recordedBy: (int) $model->recorded_by,
            updatedBy: (int) $model->updated_by,
            closedTermCorrectionReason: $model->closed_term_correction_reason !== null
                ? CorrectionReason::reconstitute($model->closed_term_correction_reason)
                : null,
            entries: $entries,
        );
    }
}
