<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use AulaX\Notifications\Domain\Announcement;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\AnnouncementId;
use AulaX\Notifications\Domain\AnnouncementRepository;

final class InMemoryAnnouncementRepository implements AnnouncementRepository
{
    /** @var array<int, Announcement> */
    public array $announcements = [];

    private int $nextId = 1;

    public function save(Announcement $announcement): AnnouncementId
    {
        $id = $announcement->id?->value ?? $this->nextId++;
        $this->announcements[$id] = Announcement::reconstitute(
            id: AnnouncementId::fromInt($id),
            authorAccountId: $announcement->authorAccountId,
            title: $announcement->title,
            body: $announcement->body,
            audience: $announcement->audience,
            recipientCount: $announcement->recipientCount,
            accountRecipientCount: $announcement->accountRecipientCount,
            sentAt: $announcement->sentAt,
        );

        return AnnouncementId::fromInt($id);
    }

    public function listFiltered(?array $gradeCodes = null, ?array $sectionIds = null): array
    {
        $items = array_values(array_filter($this->announcements, function (Announcement $a) use ($gradeCodes, $sectionIds): bool {
            if ($gradeCodes === null && $sectionIds === null) {
                return true;
            }

            if ($a->audience->type === AnnouncementAudience::TYPE_GRADE && $gradeCodes !== null) {
                return in_array($a->audience->grade, $gradeCodes, true);
            }

            if ($a->audience->type === AnnouncementAudience::TYPE_SECTION && $sectionIds !== null) {
                return in_array($a->audience->sectionId, $sectionIds, true);
            }

            return false;
        }));

        usort($items, fn (Announcement $a, Announcement $b) => [
            $b->sentAt->getTimestamp(),
            (int) $b->id?->value,
        ] <=> [
            $a->sentAt->getTimestamp(),
            (int) $a->id?->value,
        ]);

        return $items;
    }
}
