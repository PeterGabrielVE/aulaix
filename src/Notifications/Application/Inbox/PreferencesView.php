<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Inbox;

final readonly class PreferencesView
{
    public function __construct(
        public bool $emailAnnouncements,
        public bool $emailAcademic,
    ) {}
}
