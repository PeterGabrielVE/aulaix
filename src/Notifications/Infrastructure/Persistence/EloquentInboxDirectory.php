<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure\Persistence;

use AulaX\Notifications\Application\Port\InboxDirectory;
use Illuminate\Support\Facades\DB;

final readonly class EloquentInboxDirectory implements InboxDirectory
{
    public function unreadCountFor(int $accountId): int
    {
        return DB::table('notifications')
            ->where('recipient_account_id', $accountId)
            ->whereNull('read_at')
            ->count();
    }

    public function paginateFor(int $accountId, bool $onlyUnread, int $page, int $perPage = 20): array
    {
        $page = max(1, $page);
        $query = DB::table('notifications')
            ->where('recipient_account_id', $accountId);

        if ($onlyUnread) {
            $query->whereNull('read_at');
        }

        $total = (clone $query)->count();
        $rows = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get(['id', 'category', 'title', 'body', 'action_url', 'read_at', 'created_at']);

        $items = [];

        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row->id,
                'category' => (string) $row->category,
                'title' => (string) $row->title,
                'body' => (string) $row->body,
                'actionUrl' => $row->action_url !== null ? (string) $row->action_url : null,
                'readAt' => $row->read_at !== null ? (string) $row->read_at : null,
                'createdAt' => (string) $row->created_at,
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
        ];
    }

    public function readCountsForAnnouncements(array $announcementIds): array
    {
        $ids = array_values(array_unique(array_filter($announcementIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $rows = DB::table('notifications')
            ->where('source_type', 'announcement')
            ->whereIn('source_id', $ids)
            ->whereNotNull('read_at')
            ->groupBy('source_id')
            ->selectRaw('source_id, COUNT(*) AS read_count')
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->source_id] = (int) $row->read_count;
        }

        return $counts;
    }
}
