<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Aggregate root representing a roll-call session (daily per section in
 * Inicial/Primaria; per section and curriculum subject in Media General)
 * together with its student attendance entries (SPEC-018, ADR 0016).
 */
final class AttendanceSession
{
    /**
     * @param  array<int, AttendanceEntry>  $entries  Keyed by studentId.
     */
    private function __construct(
        private ?AttendanceSessionId $id,
        private readonly int $schoolYearId,
        private readonly int $term,
        private readonly int $sectionId,
        private readonly ?int $subjectId,
        private readonly DateTimeImmutable $occurredOn,
        private readonly int $recordedBy,
        private int $updatedBy,
        private ?CorrectionReason $closedTermCorrectionReason,
        private array $entries,
    ) {}

    /**
     * Records a brand-new attendance session atomically (ASI-R01.1 – R01.3,
     * R02.1, R02.2, R04.2, R04.3).
     *
     * @param  list<array{studentId: int, status: AttendanceStatus, note: ?string}>  $rawEntries
     *
     * @throws BusinessRuleViolation
     */
    public static function record(
        int $schoolYearId,
        int $term,
        int $sectionId,
        AttendanceMode $mode,
        ?int $subjectId,
        DateTimeImmutable $occurredOn,
        array $rawEntries,
        int $actorId,
        DateTimeImmutable $now,
        bool $isClosedTerm = false,
        ?string $rawCorrectionReason = null,
    ): self {
        self::assertTerm($term);
        self::assertModeMatchesSubject($mode, $subjectId);

        $correctionReason = $isClosedTerm ? CorrectionReason::of($rawCorrectionReason) : null;
        $entries = self::buildEntries($rawEntries, $actorId, $now);

        return new self(
            id: null,
            schoolYearId: $schoolYearId,
            term: $term,
            sectionId: $sectionId,
            subjectId: $subjectId,
            occurredOn: new DateTimeImmutable($occurredOn->format('Y-m-d')),
            recordedBy: $actorId,
            updatedBy: $actorId,
            closedTermCorrectionReason: $correctionReason,
            entries: $entries,
        );
    }

    /**
     * @param  list<AttendanceEntry>  $entries
     */
    public static function reconstitute(
        AttendanceSessionId $id,
        int $schoolYearId,
        int $term,
        int $sectionId,
        ?int $subjectId,
        DateTimeImmutable $occurredOn,
        int $recordedBy,
        int $updatedBy,
        ?CorrectionReason $closedTermCorrectionReason,
        array $entries,
    ): self {
        $indexed = [];

        foreach ($entries as $entry) {
            $indexed[$entry->studentId] = $entry;
        }

        return new self(
            id: $id,
            schoolYearId: $schoolYearId,
            term: $term,
            sectionId: $sectionId,
            subjectId: $subjectId,
            occurredOn: new DateTimeImmutable($occurredOn->format('Y-m-d')),
            recordedBy: $recordedBy,
            updatedBy: $updatedBy,
            closedTermCorrectionReason: $closedTermCorrectionReason,
            entries: $indexed,
        );
    }

    /**
     * Replaces/updates entries for an existing session idempotently without
     * duplicating the session or student rows (ASI-R02.5, R04.2, R04.3).
     *
     * @param  list<array{studentId: int, status: AttendanceStatus, note: ?string}>  $rawEntries
     *
     * @throws BusinessRuleViolation
     */
    public function updateEntries(
        array $rawEntries,
        int $actorId,
        DateTimeImmutable $now,
        bool $isClosedTerm = false,
        ?string $rawCorrectionReason = null,
    ): void {
        if ($isClosedTerm) {
            $this->closedTermCorrectionReason = CorrectionReason::of($rawCorrectionReason);
        }

        $next = self::buildEntries($rawEntries, $actorId, $now, $this->entries);

        // Preserve historical entries of students who were already recorded in
        // this session before moving sections or withdrawing (ASI-R02.6).
        foreach ($this->entries as $studentId => $existing) {
            if (! isset($next[$studentId])) {
                $next[$studentId] = $existing;
            }
        }

        $this->entries = $next;
        $this->updatedBy = $actorId;
    }

    /**
     * Justifies a specific student's absence in this session (ASI-R03.1, R03.2).
     *
     * @throws AttendanceNotFound
     * @throws BusinessRuleViolation
     */
    public function justifyStudent(
        int $studentId,
        JustificationReason $reason,
        int $actorId,
        DateTimeImmutable $now,
        bool $isClosedTerm = false,
    ): void {
        $entry = $this->entries[$studentId] ?? throw AttendanceNotFound::record();
        $this->entries[$studentId] = $entry->justify($reason, $actorId, $now);
        $this->updatedBy = $actorId;

        if ($isClosedTerm) {
            $this->closedTermCorrectionReason = CorrectionReason::of($reason->value, 'reason');
        }
    }

    /**
     * Justifies a student in this session only when their current entry is
     * Absent; returns true if an entry changed, false otherwise (ASI-R03.3).
     */
    public function justifyStudentIfAbsent(
        int $studentId,
        JustificationReason $reason,
        int $actorId,
        DateTimeImmutable $now,
        bool $isClosedTerm = false,
    ): bool {
        $entry = $this->entries[$studentId] ?? null;

        if ($entry === null || $entry->status !== AttendanceStatus::Absent) {
            return false;
        }

        $this->entries[$studentId] = $entry->justify($reason, $actorId, $now);
        $this->updatedBy = $actorId;

        if ($isClosedTerm) {
            $this->closedTermCorrectionReason = CorrectionReason::of($reason->value, 'reason');
        }

        return true;
    }

    public function id(): ?AttendanceSessionId
    {
        return $this->id;
    }

    public function schoolYearId(): int
    {
        return $this->schoolYearId;
    }

    public function term(): int
    {
        return $this->term;
    }

    public function sectionId(): int
    {
        return $this->sectionId;
    }

    public function subjectId(): ?int
    {
        return $this->subjectId;
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function occurredOnDate(): string
    {
        return $this->occurredOn->format('Y-m-d');
    }

    public function recordedBy(): int
    {
        return $this->recordedBy;
    }

    public function updatedBy(): int
    {
        return $this->updatedBy;
    }

    public function closedTermCorrectionReason(): ?CorrectionReason
    {
        return $this->closedTermCorrectionReason;
    }

    /**
     * @return list<AttendanceEntry>
     */
    public function entries(): array
    {
        return array_values($this->entries);
    }

    public function entryFor(int $studentId): ?AttendanceEntry
    {
        return $this->entries[$studentId] ?? null;
    }

    public function summary(): AttendanceSummary
    {
        $present = 0;
        $late = 0;
        $absent = 0;
        $justified = 0;

        foreach ($this->entries as $entry) {
            match ($entry->status) {
                AttendanceStatus::Present => $present++,
                AttendanceStatus::Late => $late++,
                AttendanceStatus::Absent => $absent++,
                AttendanceStatus::Justified => $justified++,
            };
        }

        return AttendanceSummary::fromCounts($present, $late, $absent, $justified);
    }

    /**
     * @param  list<array{studentId: int, status: AttendanceStatus, note: ?string}>  $rawEntries
     * @param  array<int, AttendanceEntry>  $existing
     * @return array<int, AttendanceEntry>
     *
     * @throws BusinessRuleViolation
     */
    private static function buildEntries(
        array $rawEntries,
        int $actorId,
        DateTimeImmutable $now,
        array $existing = [],
    ): array {
        if ($rawEntries === []) {
            throw BusinessRuleViolation::onField('entries', 'Registra al menos un estudiante en el pase de lista.');
        }

        $entries = [];

        foreach ($rawEntries as $row) {
            $studentId = $row['studentId'];

            if (isset($entries[$studentId])) {
                throw BusinessRuleViolation::onField('entries', 'No se puede repetir el mismo estudiante en una sesión de asistencia.');
            }

            $entries[$studentId] = AttendanceEntry::record(
                studentId: $studentId,
                status: $row['status'],
                rawNote: $row['note'],
                actorId: $actorId,
                now: $now,
                previous: $existing[$studentId] ?? null,
            );
        }

        return $entries;
    }

    /**
     * @throws BusinessRuleViolation
     */
    private static function assertTerm(int $term): void
    {
        if ($term < 1 || $term > 3) {
            throw BusinessRuleViolation::onField('occurred_on', 'El lapso indicado no es válido.');
        }
    }

    /**
     * @throws BusinessRuleViolation
     */
    private static function assertModeMatchesSubject(AttendanceMode $mode, ?int $subjectId): void
    {
        if ($mode === AttendanceMode::Daily && $subjectId !== null) {
            throw BusinessRuleViolation::onField('subject_id', 'En Educación Inicial y Primaria el pase de lista es diario por sección y no lleva materia.');
        }

        if ($mode === AttendanceMode::BySubject && ($subjectId === null || $subjectId <= 0)) {
            throw BusinessRuleViolation::onField('subject_id', 'En Media General debes indicar la materia del pase de lista.');
        }
    }
}
