<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure\Persistence;

use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Domain\AttendanceSummary;
use Illuminate\Support\Facades\DB;

/**
 * Light CQRS PostgreSQL aggregation directory using COUNT(*) FILTER
 * (SPEC-018 ASI-NF02, ADR 0016). Runs under active PostgreSQL RLS (S-01).
 */
final readonly class EloquentAttendanceSummaryDirectory implements AttendanceSummaryDirectory
{
    public function summariesByTermForStudents(int $schoolYearId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $rows = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->where('s.school_year_id', $schoolYearId)
            ->whereIn('r.student_id', $studentIds)
            ->groupBy('r.student_id', 's.term')
            ->selectRaw("
                r.student_id,
                s.term,
                COUNT(*) FILTER (WHERE r.status = 'present') AS present_count,
                COUNT(*) FILTER (WHERE r.status = 'late') AS late_count,
                COUNT(*) FILTER (WHERE r.status = 'absent') AS absent_count,
                COUNT(*) FILTER (WHERE r.status = 'justified') AS justified_count
            ")
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->student_id][(int) $row->term] = AttendanceSummary::fromCounts(
                present: (int) $row->present_count,
                late: (int) $row->late_count,
                unjustifiedAbsences: (int) $row->absent_count,
                justifiedAbsences: (int) $row->justified_count,
            );
        }

        return $result;
    }

    public function summariesBySubjectForStudents(int $schoolYearId, array $studentIds, ?int $term = null): array
    {
        if ($studentIds === []) {
            return [];
        }

        $query = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->where('s.school_year_id', $schoolYearId)
            ->whereNotNull('s.subject_id')
            ->whereIn('r.student_id', $studentIds);

        if ($term !== null) {
            $query->where('s.term', $term);
        }

        $rows = $query
            ->groupBy('r.student_id', 's.subject_id')
            ->selectRaw("
                r.student_id,
                s.subject_id,
                COUNT(*) FILTER (WHERE r.status = 'present') AS present_count,
                COUNT(*) FILTER (WHERE r.status = 'late') AS late_count,
                COUNT(*) FILTER (WHERE r.status = 'absent') AS absent_count,
                COUNT(*) FILTER (WHERE r.status = 'justified') AS justified_count
            ")
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->student_id][(int) $row->subject_id] = AttendanceSummary::fromCounts(
                present: (int) $row->present_count,
                late: (int) $row->late_count,
                unjustifiedAbsences: (int) $row->absent_count,
                justifiedAbsences: (int) $row->justified_count,
            );
        }

        return $result;
    }

    public function recordsForStudent(int $schoolYearId, int $studentId, ?int $term = null): array
    {
        $query = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->where('s.school_year_id', $schoolYearId)
            ->where('r.student_id', $studentId);

        if ($term !== null) {
            $query->where('s.term', $term);
        }

        $rows = $query
            ->orderByDesc('s.occurred_on')
            ->orderByDesc('r.id')
            ->select([
                'r.id as record_id',
                's.id as session_id',
                's.term',
                's.section_id',
                's.subject_id',
                's.occurred_on',
                'r.status',
                'r.note',
                'r.justified_by',
                'r.justified_at',
            ])
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $entries[] = [
                'recordId' => (int) $row->record_id,
                'sessionId' => (int) $row->session_id,
                'term' => (int) $row->term,
                'sectionId' => (int) $row->section_id,
                'subjectId' => $row->subject_id !== null ? (int) $row->subject_id : null,
                'occurredOn' => (string) $row->occurred_on,
                'status' => (string) $row->status,
                'note' => $row->note !== null ? (string) $row->note : null,
                'justifiedBy' => $row->justified_by !== null ? (int) $row->justified_by : null,
                'justifiedAt' => $row->justified_at !== null ? (string) $row->justified_at : null,
            ];
        }

        return $entries;
    }
}
