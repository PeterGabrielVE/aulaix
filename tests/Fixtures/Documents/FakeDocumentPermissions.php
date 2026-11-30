<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\Port\DocumentPermissions;

final class FakeDocumentPermissions implements DocumentPermissions
{
    public function __construct(
        public bool $canIssue = true,
        public bool $hasFullScope = true,
        public ?int $accountId = 1,
    ) {}

    public function canIssue(): bool
    {
        return $this->canIssue;
    }

    public function hasFullScope(): bool
    {
        return $this->hasFullScope;
    }

    public function currentAccountId(): ?int
    {
        return $this->accountId;
    }
}
