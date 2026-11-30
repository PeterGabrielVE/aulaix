<?php

declare(strict_types=1);

namespace Tests\Fixtures\Attendance;

use AulaX\Attendance\Application\Port\AttendancePermissions;

final class FakeAttendancePermissions implements AttendancePermissions
{
    public function __construct(
        public ?int $accountId = 1,
        public bool $canRecord = true,
        public bool $canManage = true,
        public bool $isInstitutionWide = true,
        public bool $isCoordinator = false,
    ) {}

    public function currentAccountId(): ?int
    {
        return $this->accountId;
    }

    public function canRecord(): bool
    {
        return $this->canRecord;
    }

    public function canManage(): bool
    {
        return $this->canManage;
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
