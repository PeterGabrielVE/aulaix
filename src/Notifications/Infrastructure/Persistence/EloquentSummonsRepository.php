<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsId;
use AulaX\Notifications\Domain\SummonsReason;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Notifications\Domain\SummonsStatus;
use DateTimeImmutable;

final readonly class EloquentSummonsRepository implements SummonsRepository
{
    public function findById(SummonsId $id, bool $forUpdate = false): ?Summons
    {
        $query = SummonsModel::query()->whereKey($id->value);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $model = $query->first();

        return $model === null ? null : self::toDomain($model);
    }

    public function save(Summons $summons): SummonsId
    {
        $model = $summons->id() === null
            ? new SummonsModel
            : (SummonsModel::query()->find($summons->id()->value) ?? new SummonsModel);

        $model->fill([
            'student_id' => $summons->studentId(),
            'school_year_id' => $summons->schoolYearId(),
            'section_id' => $summons->sectionId(),
            'grade_code' => $summons->gradeCode(),
            'created_by' => $summons->createdBy(),
            'scheduled_at' => $summons->scheduledAt()->format('Y-m-d H:i:s'),
            'location' => $summons->location(),
            'reason_category' => $summons->reasonCategory()->value,
            'detail' => $summons->detail(),
            'status' => $summons->status()->value,
            'reschedule_requested_at' => $summons->rescheduleRequestedAt()?->format('Y-m-d H:i:s'),
            'reschedule_request_note' => $summons->rescheduleRequestNote(),
            'reschedule_requested_by' => $summons->rescheduleRequestedBy(),
            'confirmed_at' => $summons->confirmedAt()?->format('Y-m-d H:i:s'),
            'confirmed_by' => $summons->confirmedBy(),
            'closed_at' => $summons->closedAt()?->format('Y-m-d H:i:s'),
            'closed_by' => $summons->closedBy(),
            'outcome_notes' => $summons->outcomeNotes(),
            'cancel_reason' => $summons->cancelReason(),
        ]);
        $model->save();

        return SummonsId::fromInt((int) $model->id);
    }

    public function listFiltered(
        ?string $status = null,
        ?array $gradeCodes = null,
        ?array $sectionIds = null,
        ?array $studentIds = null,
        ?int $createdBy = null,
    ): array {
        $query = SummonsModel::query();

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($gradeCodes !== null || $sectionIds !== null || $studentIds !== null || $createdBy !== null) {
            $query->where(function ($scope) use ($gradeCodes, $sectionIds, $studentIds, $createdBy) {
                $applied = false;

                if ($gradeCodes !== null && $gradeCodes !== []) {
                    $scope->orWhereIn('grade_code', $gradeCodes);
                    $applied = true;
                }

                if ($sectionIds !== null && $sectionIds !== []) {
                    $scope->orWhereIn('section_id', $sectionIds);
                    $applied = true;
                }

                if ($studentIds !== null && $studentIds !== []) {
                    $scope->orWhereIn('student_id', $studentIds);
                    $applied = true;
                }

                if ($createdBy !== null) {
                    $scope->orWhere('created_by', $createdBy);
                    $applied = true;
                }

                if (! $applied) {
                    $scope->whereRaw('1 = 0');
                }
            });
        }

        return $query
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id')
            ->get()
            ->map(self::toDomain(...))
            ->values()
            ->all();
    }

    private static function toDomain(SummonsModel $model): Summons
    {
        return Summons::reconstitute(
            id: SummonsId::fromInt((int) $model->id),
            studentId: (int) $model->student_id,
            schoolYearId: (int) $model->school_year_id,
            sectionId: (int) $model->section_id,
            gradeCode: $model->grade_code,
            createdBy: (int) $model->created_by,
            scheduledAt: new DateTimeImmutable($model->scheduled_at->toIso8601String()),
            location: $model->location,
            reasonCategory: SummonsReason::from($model->reason_category),
            detail: $model->detail,
            status: SummonsStatus::from($model->status),
            rescheduleRequestedAt: $model->reschedule_requested_at !== null
                ? new DateTimeImmutable($model->reschedule_requested_at->toIso8601String())
                : null,
            rescheduleRequestNote: $model->reschedule_request_note,
            rescheduleRequestedBy: $model->reschedule_requested_by !== null ? (int) $model->reschedule_requested_by : null,
            confirmedAt: $model->confirmed_at !== null
                ? new DateTimeImmutable($model->confirmed_at->toIso8601String())
                : null,
            confirmedBy: $model->confirmed_by !== null ? (int) $model->confirmed_by : null,
            closedAt: $model->closed_at !== null
                ? new DateTimeImmutable($model->closed_at->toIso8601String())
                : null,
            closedBy: $model->closed_by !== null ? (int) $model->closed_by : null,
            outcomeNotes: $model->outcome_notes,
            cancelReason: $model->cancel_reason,
        );
    }
}
