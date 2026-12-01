<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationId;
use AulaX\Notifications\Domain\NotificationMessage;
use AulaX\Notifications\Domain\NotificationRepository;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentNotificationRepository implements NotificationRepository
{
    public function findById(NotificationId $id): ?NotificationMessage
    {
        $model = NotificationModel::query()->find($id->value);

        return $model === null ? null : self::toDomain($model);
    }

    public function save(NotificationMessage $message): NotificationId
    {
        $model = $message->id() === null
            ? new NotificationModel
            : (NotificationModel::query()->find($message->id()->value) ?? new NotificationModel);

        $model->fill([
            'recipient_account_id' => $message->recipientAccountId(),
            'category' => $message->category()->value,
            'title' => $message->title(),
            'body' => $message->body(),
            'action_url' => $message->actionUrl(),
            'source_type' => $message->sourceType(),
            'source_id' => $message->sourceId(),
            'dedup_key' => $message->dedupKey(),
            'read_at' => $message->readAt()?->format('Y-m-d H:i:s'),
        ]);

        if ($message->id() === null) {
            $model->created_at = $message->createdAt()->format('Y-m-d H:i:s');
        }

        $model->save();

        return NotificationId::fromInt((int) $model->id);
    }

    public function saveMany(array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $rows = [];

        foreach ($messages as $message) {
            $ts = $message->createdAt()->format('Y-m-d H:i:s');
            $rows[] = [
                'recipient_account_id' => $message->recipientAccountId(),
                'category' => $message->category()->value,
                'title' => $message->title(),
                'body' => $message->body(),
                'action_url' => $message->actionUrl(),
                'source_type' => $message->sourceType(),
                'source_id' => $message->sourceId(),
                'dedup_key' => $message->dedupKey(),
                'read_at' => $message->readAt()?->format('Y-m-d H:i:s'),
                'created_at' => $ts,
                'updated_at' => $ts,
            ];
        }

        // Postgres RLS DEFAULT fills institution_id on bulk insert (S-01, NOT-NF02).
        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('notifications')->insert($chunk);
        }
    }

    public function markAllReadFor(int $accountId, DateTimeImmutable $at): int
    {
        $ts = $at->format('Y-m-d H:i:s');

        return DB::table('notifications')
            ->where('recipient_account_id', $accountId)
            ->whereNull('read_at')
            ->update([
                'read_at' => $ts,
                'updated_at' => $ts,
            ]);
    }

    public function existsRecentWithDedupKey(string $dedupKey, DateTimeImmutable $since): bool
    {
        return DB::table('notifications')
            ->where('dedup_key', $dedupKey)
            ->where('created_at', '>=', $since->format('Y-m-d H:i:s'))
            ->exists();
    }

    private static function toDomain(NotificationModel $model): NotificationMessage
    {
        return NotificationMessage::reconstitute(
            id: NotificationId::fromInt((int) $model->id),
            recipientAccountId: (int) $model->recipient_account_id,
            category: NotificationCategory::from($model->category),
            title: $model->title,
            body: $model->body,
            actionUrl: $model->action_url,
            sourceType: $model->source_type,
            sourceId: $model->source_id !== null ? (int) $model->source_id : null,
            dedupKey: $model->dedup_key,
            readAt: $model->read_at !== null ? new DateTimeImmutable($model->read_at->toIso8601String()) : null,
            createdAt: new DateTimeImmutable($model->created_at->toIso8601String()),
        );
    }
}
