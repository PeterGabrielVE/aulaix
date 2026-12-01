<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Port;

interface NotificationPermissions
{
    public function currentAccountId(): ?int;

    public function canCreateSummons(): bool;

    public function canSendAnnouncements(): bool;

    public function isInstitutionWide(): bool;

    public function isCoordinator(): bool;
}
