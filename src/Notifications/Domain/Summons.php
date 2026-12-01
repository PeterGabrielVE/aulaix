<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

/**
 * Formal guardian summons aggregate root enforcing strict lifecycle transitions
 * and immutable final states (SPEC-019 NOT-R04, NOT-R05).
 */
final class Summons
{
    public const int MAX_LOCATION_LENGTH = 150;

    public const int MAX_DETAIL_LENGTH = 500;

    public const int MAX_NOTE_LENGTH = 300;

    public const int MAX_OUTCOME_LENGTH = 1000;

    private function __construct(
        private readonly ?SummonsId $id,
        private readonly int $studentId,
        private readonly int $schoolYearId,
        private readonly int $sectionId,
        private readonly string $gradeCode,
        private readonly int $createdBy,
        private DateTimeImmutable $scheduledAt,
        private string $location,
        private readonly SummonsReason $reasonCategory,
        private readonly string $detail,
        private SummonsStatus $status,
        private ?DateTimeImmutable $rescheduleRequestedAt,
        private ?string $rescheduleRequestNote,
        private ?int $rescheduleRequestedBy,
        private ?DateTimeImmutable $confirmedAt,
        private ?int $confirmedBy,
        private ?DateTimeImmutable $closedAt,
        private ?int $closedBy,
        private ?string $outcomeNotes,
        private ?string $cancelReason,
    ) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function create(
        int $studentId,
        int $schoolYearId,
        int $sectionId,
        string $gradeCode,
        int $createdBy,
        DateTimeImmutable $scheduledAt,
        string $location,
        SummonsReason $reasonCategory,
        string $detail,
        DateTimeImmutable $now,
    ): self {
        if ($scheduledAt <= $now) {
            throw BusinessRuleViolation::onField('scheduled_at', 'La fecha y hora de la citación debe ser posterior al momento actual.');
        }

        $cleanLocation = self::cleanRequired($location, self::MAX_LOCATION_LENGTH, 'location', 'Indica el lugar de la citación (máximo 150 caracteres).');
        $cleanDetail = self::cleanRequired($detail, self::MAX_DETAIL_LENGTH, 'detail', 'Indica el detalle o motivo de la citación (máximo 500 caracteres).');

        return new self(
            id: null,
            studentId: $studentId,
            schoolYearId: $schoolYearId,
            sectionId: $sectionId,
            gradeCode: $gradeCode,
            createdBy: $createdBy,
            scheduledAt: $scheduledAt,
            location: $cleanLocation,
            reasonCategory: $reasonCategory,
            detail: $cleanDetail,
            status: SummonsStatus::Pending,
            rescheduleRequestedAt: null,
            rescheduleRequestNote: null,
            rescheduleRequestedBy: null,
            confirmedAt: null,
            confirmedBy: null,
            closedAt: null,
            closedBy: null,
            outcomeNotes: null,
            cancelReason: null,
        );
    }

    public static function reconstitute(
        SummonsId $id,
        int $studentId,
        int $schoolYearId,
        int $sectionId,
        string $gradeCode,
        int $createdBy,
        DateTimeImmutable $scheduledAt,
        string $location,
        SummonsReason $reasonCategory,
        string $detail,
        SummonsStatus $status,
        ?DateTimeImmutable $rescheduleRequestedAt,
        ?string $rescheduleRequestNote,
        ?int $rescheduleRequestedBy,
        ?DateTimeImmutable $confirmedAt,
        ?int $confirmedBy,
        ?DateTimeImmutable $closedAt,
        ?int $closedBy,
        ?string $outcomeNotes,
        ?string $cancelReason,
    ): self {
        return new self(
            id: $id,
            studentId: $studentId,
            schoolYearId: $schoolYearId,
            sectionId: $sectionId,
            gradeCode: $gradeCode,
            createdBy: $createdBy,
            scheduledAt: $scheduledAt,
            location: $location,
            reasonCategory: $reasonCategory,
            detail: $detail,
            status: $status,
            rescheduleRequestedAt: $rescheduleRequestedAt,
            rescheduleRequestNote: $rescheduleRequestNote,
            rescheduleRequestedBy: $rescheduleRequestedBy,
            confirmedAt: $confirmedAt,
            confirmedBy: $confirmedBy,
            closedAt: $closedAt,
            closedBy: $closedBy,
            outcomeNotes: $outcomeNotes,
            cancelReason: $cancelReason,
        );
    }

    /**
     * Guardian confirms attendance while pending (NOT-R05.1, R05.5).
     *
     * @throws BusinessRuleViolation
     */
    public function confirm(int $guardianAccountId, DateTimeImmutable $now): void
    {
        if ($this->status->isFinal()) {
            throw BusinessRuleViolation::onField('status', 'Esta citación ya está cerrada y no admite cambios.');
        }

        if ($this->status !== SummonsStatus::Pending) {
            throw BusinessRuleViolation::onField('status', 'Solo se pueden confirmar citaciones pendientes.');
        }

        $this->status = SummonsStatus::Confirmed;
        $this->confirmedAt = $now;
        $this->confirmedBy = $guardianAccountId;
        $this->rescheduleRequestedAt = null;
        $this->rescheduleRequestNote = null;
        $this->rescheduleRequestedBy = null;
    }

    /**
     * Guardian requests a new date/time with a short note while pending (NOT-R05.1, R05.5).
     *
     * @throws BusinessRuleViolation
     */
    public function requestReschedule(int $guardianAccountId, string $note, DateTimeImmutable $now): void
    {
        if ($this->status->isFinal()) {
            throw BusinessRuleViolation::onField('status', 'Esta citación ya está cerrada y no admite cambios.');
        }

        if ($this->status !== SummonsStatus::Pending) {
            throw BusinessRuleViolation::onField('status', 'Solo se puede solicitar reprogramación sobre citaciones pendientes.');
        }

        $this->rescheduleRequestNote = self::cleanRequired($note, self::MAX_NOTE_LENGTH, 'note', 'Indica el motivo o disponibilidad para reprogramar (máximo 300 caracteres).');
        $this->rescheduleRequestedAt = $now;
        $this->rescheduleRequestedBy = $guardianAccountId;
    }

    /**
     * Staff reschedules a non-final summons to a future date/time (NOT-R04.5, R05.5).
     *
     * @throws BusinessRuleViolation
     */
    public function reschedule(
        DateTimeImmutable $newScheduledAt,
        ?string $newLocation,
        string $reason,
        DateTimeImmutable $now,
    ): string {
        if ($this->status->isFinal()) {
            throw BusinessRuleViolation::onField('status', 'No se puede reprogramar una citación ya finalizada o cancelada.');
        }

        if ($newScheduledAt <= $now) {
            throw BusinessRuleViolation::onField('scheduled_at', 'La nueva fecha y hora debe ser posterior al momento actual.');
        }

        $cleanReason = self::cleanRequired($reason, self::MAX_NOTE_LENGTH, 'reason', 'Indica el motivo de la reprogramación (máximo 300 caracteres).');

        if ($newLocation !== null && trim($newLocation) !== '') {
            $this->location = self::cleanRequired($newLocation, self::MAX_LOCATION_LENGTH, 'location', 'El lugar no puede superar los 150 caracteres.');
        }

        $this->scheduledAt = $newScheduledAt;
        $this->status = SummonsStatus::Pending;
        $this->confirmedAt = null;
        $this->confirmedBy = null;
        $this->rescheduleRequestedAt = null;
        $this->rescheduleRequestNote = null;
        $this->rescheduleRequestedBy = null;

        return $cleanReason;
    }

    /**
     * Closes a non-final summons as attended or no_show with optional meeting notes (NOT-R05.3, R05.5).
     *
     * @throws BusinessRuleViolation
     */
    public function close(
        SummonsStatus $outcome,
        ?string $outcomeNotes,
        int $actorId,
        DateTimeImmutable $now,
    ): void {
        if ($this->status->isFinal()) {
            throw BusinessRuleViolation::onField('status', 'Esta citación ya está finalizada.');
        }

        if ($outcome !== SummonsStatus::Attended && $outcome !== SummonsStatus::NoShow) {
            throw BusinessRuleViolation::onField('outcome', 'El cierre debe ser «asistió» o «no asistió».');
        }

        $cleanNotes = null;

        if ($outcomeNotes !== null && trim($outcomeNotes) !== '') {
            $trimmed = trim($outcomeNotes);

            if (mb_strlen($trimmed) > self::MAX_OUTCOME_LENGTH) {
                throw BusinessRuleViolation::onField('outcome_notes', 'Los acuerdos no pueden superar los 1000 caracteres.');
            }

            $cleanNotes = $trimmed;
        }

        $this->status = $outcome;
        $this->outcomeNotes = $cleanNotes;
        $this->closedAt = $now;
        $this->closedBy = $actorId;
    }

    /**
     * Cancels a non-final summons with a mandatory reason (NOT-R05.4, R05.5).
     *
     * @throws BusinessRuleViolation
     */
    public function cancel(string $reason, int $actorId, DateTimeImmutable $now): void
    {
        if ($this->status->isFinal()) {
            throw BusinessRuleViolation::onField('status', 'Esta citación ya está finalizada y no puede cancelarse.');
        }

        $this->cancelReason = self::cleanRequired($reason, self::MAX_NOTE_LENGTH, 'reason', 'Indica el motivo de la cancelación (máximo 300 caracteres).');
        $this->status = SummonsStatus::Cancelled;
        $this->closedAt = $now;
        $this->closedBy = $actorId;
    }

    public function id(): ?SummonsId
    {
        return $this->id;
    }

    public function studentId(): int
    {
        return $this->studentId;
    }

    public function schoolYearId(): int
    {
        return $this->schoolYearId;
    }

    public function sectionId(): int
    {
        return $this->sectionId;
    }

    public function gradeCode(): string
    {
        return $this->gradeCode;
    }

    public function createdBy(): int
    {
        return $this->createdBy;
    }

    public function scheduledAt(): DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function location(): string
    {
        return $this->location;
    }

    public function reasonCategory(): SummonsReason
    {
        return $this->reasonCategory;
    }

    public function detail(): string
    {
        return $this->detail;
    }

    public function status(): SummonsStatus
    {
        return $this->status;
    }

    public function rescheduleRequestedAt(): ?DateTimeImmutable
    {
        return $this->rescheduleRequestedAt;
    }

    public function rescheduleRequestNote(): ?string
    {
        return $this->rescheduleRequestNote;
    }

    public function rescheduleRequestedBy(): ?int
    {
        return $this->rescheduleRequestedBy;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function confirmedBy(): ?int
    {
        return $this->confirmedBy;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function closedBy(): ?int
    {
        return $this->closedBy;
    }

    public function outcomeNotes(): ?string
    {
        return $this->outcomeNotes;
    }

    public function cancelReason(): ?string
    {
        return $this->cancelReason;
    }

    /**
     * @throws BusinessRuleViolation
     */
    private static function cleanRequired(string $raw, int $maxLength, string $field, string $message): string
    {
        $trimmed = trim($raw);

        if ($trimmed === '' || mb_strlen($trimmed) > $maxLength) {
            throw BusinessRuleViolation::onField($field, $message);
        }

        return $trimmed;
    }
}
