<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

/**
 * Per-account, per-institution email notification preferences
 * (SPEC-019 NOT-R02.1, R02.3). Inbox notifications stay always active;
 * formal summons always allow email delivery.
 */
final readonly class NotificationPreferences
{
    public function __construct(
        public int $accountId,
        public bool $emailAnnouncements = true,
        public bool $emailAcademic = true,
    ) {}

    public static function defaultsFor(int $accountId): self
    {
        return new self($accountId, true, true);
    }

    public function allowsEmailFor(NotificationCategory $category): bool
    {
        return match ($category) {
            NotificationCategory::Summons => true,
            NotificationCategory::Announcement,
            NotificationCategory::Billing => $this->emailAnnouncements,
            NotificationCategory::Calendar,
            NotificationCategory::Attendance,
            NotificationCategory::ReportCard => $this->emailAcademic,
        };
    }

    public function withEmailSettings(bool $emailAnnouncements, bool $emailAcademic): self
    {
        return new self($this->accountId, $emailAnnouncements, $emailAcademic);
    }
}
