<?php

declare(strict_types=1);

namespace AulaX\IdentityAccess\Application\Members;

/**
 * Public Application query for SPEC-019 Notifications (A-06): returns active
 * institution members holding any of the requested base roles (with email for
 * queued notifications, deduplicated per account).
 */
interface ActiveMembersByRoleQuery
{
    /**
     * @param  list<string>  $roles
     * @return list<array{accountId: int, name: string, email: string}>
     */
    public function __invoke(array $roles): array;

    /**
     * @param  list<int>  $accountIds
     * @return list<array{accountId: int, name: string, email: string}>
     */
    public function byAccountIds(array $accountIds): array;
}
