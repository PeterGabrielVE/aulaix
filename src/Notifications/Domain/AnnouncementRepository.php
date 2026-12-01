<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

interface AnnouncementRepository
{
    public function save(Announcement $announcement): AnnouncementId;

    /**
     * @param  ?list<string>  $gradeCodes  Coordinator restriction (null = all).
     * @param  ?list<int>  $sectionIds  Coordinator restriction (null = all).
     * @return list<Announcement>
     */
    public function listFiltered(?array $gradeCodes = null, ?array $sectionIds = null): array;
}
