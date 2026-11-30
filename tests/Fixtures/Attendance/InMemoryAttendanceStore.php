<?php

declare(strict_types=1);

namespace Tests\Fixtures\Attendance;

use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Domain\AttendanceEntry;
use AulaX\Attendance\Domain\AttendanceRecordId;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionId;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\AttendanceSummary;
use AulaX\Attendance\Domain\DateRange;
use DateTimeImmutable;

/**
 * In-memory AttendanceSessionRepository + AttendanceSummaryDirectory for fast,
 * framework-free Application unit tests (constitution Q-01).
 */
final class InMemoryAttendanceStore implements AttendanceSessionRepository, AttendanceSummaryDirectory
{
    /** @var array<int, AttendanceSession> */
    private array $sessions = [];

    private int $nextSessionId = 1;

    private int $nextRecordId = 1;

    public function findById(AttendanceSessionId $id): ?AttendanceSession
    {
        return $this->sessions[$id->value] ?? null;
    }

    public function findByKey(
        int $sectionId,
        ?int $subjectId,
        DateTimeImmutable $occurredOn,
        bool $forUpdate = false,
    ): ?AttendanceSession {
        $date = $occurredOn->format('Y-m-d');

        foreach ($this->sessions as $session) {
            if (
                $session->sectionId() === $sectionId
                && $session->subjectId() === $subjectId
                && $session->occurredOnDate() === $date
            ) {
                return $session;
            }
        }

        return null;
    }

    public function findByRecordId(AttendanceRecordId $recordId, bool $forUpdate = false): ?array
    {
        foreach ($this->sessions as $session) {
            foreach ($session->entries() as $entry) {
                if ($entry->id !== null && $entry->id->equals($recordId)) {
                    return ['session' => $session, 'studentId' => $entry->studentId];
                }
            }
        }

        return null;
    }

    public function findForStudentInRange(
        int $schoolYearId,
        int $studentId,
        DateRange $range,
        bool $forUpdate = false,
    ): array {
        $matched = [];

        foreach ($this->sessions as $session) {
            if (
                $session->schoolYearId() === $schoolYearId
                && $range->contains($session->occurredOn())
                && $session->entryFor($studentId) !== null
            ) {
                $matched[] = $session;
            }
        }

        usort($matched, static fn (AttendanceSession $a, AttendanceSession $b) => strcmp($a->occurredOnDate(), $b->occurredOnDate()));

        return $matched;
    }

    public function save(AttendanceSession $session): AttendanceSession
    {
        $sessionId = $session->id() ?? AttendanceSessionId::fromInt($this->nextSessionId++);
        $assignedEntries = [];

        foreach ($session->entries() as $entry) {
            $recordId = $entry->id ?? AttendanceRecordId::fromInt($this->nextRecordId++);
            $assignedEntries[] = AttendanceEntry::reconstitute(
                id: $recordId,
                studentId: $entry->studentId,
                status: $entry->status,
                note: $entry->note,
                justifiedBy: $entry->justifiedBy,
                justifiedAt: $entry->justifiedAt,
            );
        }

        $saved = AttendanceSession::reconstitute(
            id: $sessionId,
            schoolYearId: $session->schoolYearId(),
            term: $session->term(),
            sectionId: $session->sectionId(),
            subjectId: $session->subjectId(),
            occurredOn: $session->occurredOn(),
            recordedBy: $session->recordedBy(),
            updatedBy: $session->updatedBy(),
            closedTermCorrectionReason: $session->closedTermCorrectionReason(),
            entries: $assignedEntries,
        );

        $this->sessions[$sessionId->value] = $saved;

        return $saved;
    }

    public function count(): int
    {
        return count($this->sessions);
    }

    public function summariesByTermForStudents(int $schoolYearId, array $studentIds): array
    {
        $wanted = array_flip($studentIds);
        $buckets = [];

        foreach ($this->sessions as $session) {
            if ($session->schoolYearId() !== $schoolYearId) {
                continue;
            }

            foreach ($session->entries() as $entry) {
                if (! isset($wanted[$entry->studentId])) {
                    continue;
                }

                $buckets[$entry->studentId][$session->term()] ??= ['present' => 0, 'late' => 0, 'absent' => 0, 'justified' => 0];
                $buckets[$entry->studentId][$session->term()][$entry->status->value]++;
            }
        }

        $result = [];

        foreach ($buckets as $studentId => $terms) {
            foreach ($terms as $term => $c) {
                $result[$studentId][$term] = AttendanceSummary::fromCounts($c['present'], $c['late'], $c['absent'], $c['justified']);
            }
        }

        return $result;
    }

    public function summariesBySubjectForStudents(int $schoolYearId, array $studentIds, ?int $term = null): array
    {
        $wanted = array_flip($studentIds);
        $buckets = [];

        foreach ($this->sessions as $session) {
            if ($session->schoolYearId() !== $schoolYearId || $session->subjectId() === null) {
                continue;
            }

            if ($term !== null && $session->term() !== $term) {
                continue;
            }

            foreach ($session->entries() as $entry) {
                if (! isset($wanted[$entry->studentId])) {
                    continue;
                }

                $buckets[$entry->studentId][$session->subjectId()] ??= ['present' => 0, 'late' => 0, 'absent' => 0, 'justified' => 0];
                $buckets[$entry->studentId][$session->subjectId()][$entry->status->value]++;
            }
        }

        $result = [];

        foreach ($buckets as $studentId => $subjects) {
            foreach ($subjects as $subjectId => $c) {
                $result[$studentId][$subjectId] = AttendanceSummary::fromCounts($c['present'], $c['late'], $c['absent'], $c['justified']);
            }
        }

        return $result;
    }

    public function recordsForStudent(int $schoolYearId, int $studentId, ?int $term = null): array
    {
        $rows = [];

        foreach ($this->sessions as $session) {
            if ($session->schoolYearId() !== $schoolYearId) {
                continue;
            }

            if ($term !== null && $session->term() !== $term) {
                continue;
            }

            $entry = $session->entryFor($studentId);

            if ($entry === null) {
                continue;
            }

            $rows[] = [
                'recordId' => (int) $entry->id?->value,
                'sessionId' => (int) $session->id()?->value,
                'term' => $session->term(),
                'sectionId' => $session->sectionId(),
                'subjectId' => $session->subjectId(),
                'occurredOn' => $session->occurredOnDate(),
                'status' => $entry->status->value,
                'note' => $entry->note->value,
                'justifiedBy' => $entry->justifiedBy,
                'justifiedAt' => $entry->justifiedAt?->format('Y-m-d H:i:s'),
            ];
        }

        usort($rows, static fn (array $a, array $b) => [$b['occurredOn'], $b['recordId']] <=> [$a['occurredOn'], $a['recordId']]);

        return $rows;
    }
}
