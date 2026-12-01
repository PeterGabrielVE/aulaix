<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use AulaX\Notifications\Application\Port\NotificationPermissions;

final class FakeNotificationPermissions implements NotificationPermissions
{
    public function __construct(
        public ?int $accountId = 1,
        public bool $canCreateSummons = true,
        public bool $canSendAnnouncements = true,
        public bool $isInstitutionWide = true,
        public bool $isCoordinator = false,
    ) {}

    public function asDirector(int $accountId = 1): self
    {
        $this->accountId = $accountId;
        $this->canCreateSummons = true;
        $this->canSendAnnouncements = true;
        $this->isInstitutionWide = true;
        $this->isCoordinator = false;

        return $this;
    }

    public function asCoordinator(int $accountId = 2): self
    {
        $this->accountId = $accountId;
        $this->canCreateSummons = true;
        $this->canSendAnnouncements = true;
        $this->isInstitutionWide = false;
        $this->isCoordinator = true;

        return $this;
    }

    public function asTeacher(int $accountId = 3): self
    {
        $this->accountId = $accountId;
        $this->canCreateSummons = true;
        $this->canSendAnnouncements = false;
        $this->isInstitutionWide = false;
        $this->isCoordinator = false;

        return $this;
    }

    public function asGuardian(int $accountId = 10): self
    {
        $this->accountId = $accountId;
        $this->canCreateSummons = false;
        $this->canSendAnnouncements = false;
        $this->isInstitutionWide = false;
        $this->isCoordinator = false;

        return $this;
    }

    public function currentAccountId(): ?int
    {
        return $this->accountId;
    }

    public function canCreateSummons(): bool
    {
        return $this->canCreateSummons;
    }

    public function canSendAnnouncements(): bool
    {
        return $this->canSendAnnouncements;
    }

    public function isInstitutionWide(): bool
    {
        return $this->isInstitutionWide;
    }

    public function isCoordinator(): bool
    {
        return $this->isCoordinator;
    }
}
