<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Individual student attendance entry inside an AttendanceSession aggregate
 * (SPEC-018 ASI-R02.1, R02.2, R03.1, R03.2).
 */
final readonly class AttendanceEntry
{
    private function __construct(
        public ?AttendanceRecordId $id,
        public int $studentId,
        public AttendanceStatus $status,
        public AttendanceNote $note,
        public ?int $justifiedBy,
        public ?DateTimeImmutable $justifiedAt,
    ) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function record(
        int $studentId,
        AttendanceStatus $status,
        ?string $rawNote,
        int $actorId,
        DateTimeImmutable $now,
        ?self $previous = null,
    ): self {
        if ($studentId <= 0) {
            throw BusinessRuleViolation::onField('entries', 'El estudiante indicado no es válido.');
        }

        if ($status === AttendanceStatus::Justified) {
            $note = AttendanceNote::required($rawNote, 'entries');
            $unchangedJustification = $previous !== null
                && $previous->status === AttendanceStatus::Justified
                && $previous->note->value === $note->value
                && $previous->justifiedBy !== null
                && $previous->justifiedAt !== null;

            return new self(
                id: $previous?->id,
                studentId: $studentId,
                status: $status,
                note: $note,
                justifiedBy: $unchangedJustification ? $previous->justifiedBy : $actorId,
                justifiedAt: $unchangedJustification ? $previous->justifiedAt : $now,
            );
        }

        return new self(
            id: $previous?->id,
            studentId: $studentId,
            status: $status,
            note: AttendanceNote::optional($rawNote, 'entries'),
            justifiedBy: null,
            justifiedAt: null,
        );
    }

    public static function reconstitute(
        AttendanceRecordId $id,
        int $studentId,
        AttendanceStatus $status,
        AttendanceNote $note,
        ?int $justifiedBy,
        ?DateTimeImmutable $justifiedAt,
    ): self {
        return new self(
            id: $id,
            studentId: $studentId,
            status: $status,
            note: $note,
            justifiedBy: $justifiedBy,
            justifiedAt: $justifiedAt,
        );
    }

    /**
     * Transitions an unjustified absence to justified (ASI-R03.1, R03.2).
     *
     * @throws BusinessRuleViolation
     */
    public function justify(JustificationReason $reason, int $actorId, DateTimeImmutable $now): self
    {
        if ($this->status !== AttendanceStatus::Absent) {
            throw BusinessRuleViolation::onField('record_id', 'Solo se pueden justificar asientos en estado Ausente.');
        }

        return new self(
            id: $this->id,
            studentId: $this->studentId,
            status: AttendanceStatus::Justified,
            note: AttendanceNote::required($reason->value, 'reason'),
            justifiedBy: $actorId,
            justifiedAt: $now,
        );
    }
}
