<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use AulaX\Notifications\Domain\Announcement;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\AnnouncementId;
use AulaX\Notifications\Domain\AnnouncementRepository;
use DateTimeImmutable;

final readonly class EloquentAnnouncementRepository implements AnnouncementRepository
{
    public function save(Announcement $announcement): AnnouncementId
    {
        $model = new AnnouncementModel;
        $model->fill([
            'author_account_id' => $announcement->authorAccountId,
            'title' => $announcement->title,
            'body' => $announcement->body,
            'audience_type' => $announcement->audience->type,
            'audience_level' => $announcement->audience->level,
            'audience_grade' => $announcement->audience->grade,
            'audience_section_id' => $announcement->audience->sectionId,
            'target_roles' => $announcement->audience->targetRoles,
            'recipient_count' => $announcement->recipientCount,
            'account_recipient_count' => $announcement->accountRecipientCount,
            'sent_at' => $announcement->sentAt->format('Y-m-d H:i:s'),
        ]);
        $model->save();

        return AnnouncementId::fromInt((int) $model->id);
    }

    public function listFiltered(?array $gradeCodes = null, ?array $sectionIds = null): array
    {
        $query = AnnouncementModel::query();

        if ($gradeCodes !== null || $sectionIds !== null) {
            $query->where(function ($scope) use ($gradeCodes, $sectionIds) {
                $applied = false;

                if ($gradeCodes !== null && $gradeCodes !== []) {
                    $scope->orWhereIn('audience_grade', $gradeCodes);
                    $applied = true;
                }

                if ($sectionIds !== null && $sectionIds !== []) {
                    $scope->orWhereIn('audience_section_id', $sectionIds);
                    $applied = true;
                }

                if (! $applied) {
                    $scope->whereRaw('1 = 0');
                }
            });
        }

        return $query
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AnnouncementModel $model) => Announcement::reconstitute(
                id: AnnouncementId::fromInt((int) $model->id),
                authorAccountId: (int) $model->author_account_id,
                title: $model->title,
                body: $model->body,
                audience: AnnouncementAudience::reconstitute(
                    type: $model->audience_type,
                    level: $model->audience_level,
                    grade: $model->audience_grade,
                    sectionId: $model->audience_section_id !== null ? (int) $model->audience_section_id : null,
                    targetRoles: $model->target_roles,
                ),
                recipientCount: (int) $model->recipient_count,
                accountRecipientCount: (int) $model->account_recipient_count,
                sentAt: new DateTimeImmutable($model->sent_at->toIso8601String()),
            ))
            ->values()
            ->all();
    }
}
