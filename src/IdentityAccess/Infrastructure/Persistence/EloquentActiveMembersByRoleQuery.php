<?php

declare(strict_types=1);

namespace AulaX\IdentityAccess\Infrastructure\Persistence;

use AulaX\IdentityAccess\Application\Members\ActiveMembersByRoleQuery;
use AulaX\IdentityAccess\Domain\Membership\MembershipStatus;
use AulaX\Tenancy\Application\CurrentTenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EloquentActiveMembersByRoleQuery implements ActiveMembersByRoleQuery
{
    public function __construct(private CurrentTenant $tenant) {}

    public function __invoke(array $roles): array
    {
        $institutionId = $this->tenant->institutionId()?->value;
        $roleNames = array_values(array_unique(array_filter(array_map('trim', $roles), fn (string $r) => $r !== '')));

        if ($institutionId === null || $roleNames === []) {
            return [];
        }

        $teamKey = config('permission.column_names.team_foreign_key');
        $morphClass = (new AccountModel)->getMorphClass();

        return DB::table('users')
            ->join('institution_memberships as membership', 'membership.user_id', '=', 'users.id')
            ->where('membership.institution_id', $institutionId)
            ->where('membership.status', MembershipStatus::Active->value)
            ->whereExists(fn (Builder $assigned) => $assigned
                ->selectRaw('1')
                ->from(config('permission.table_names.model_has_roles').' as assigned')
                ->join('roles', 'roles.id', '=', 'assigned.role_id')
                ->whereColumn('assigned.model_id', 'users.id')
                ->where('assigned.model_type', $morphClass)
                ->where('assigned.'.$teamKey, $institutionId)
                ->whereIn('roles.name', $roleNames))
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'users.email'])
            ->map(fn (object $row) => [
                'accountId' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
            ])
            ->values()
            ->all();
    }

    public function byAccountIds(array $accountIds): array
    {
        $institutionId = $this->tenant->institutionId()?->value;
        $ids = array_values(array_unique(array_filter($accountIds, fn (int $id) => $id > 0)));

        if ($institutionId === null || $ids === []) {
            return [];
        }

        return DB::table('users')
            ->join('institution_memberships as membership', 'membership.user_id', '=', 'users.id')
            ->where('membership.institution_id', $institutionId)
            ->where('membership.status', MembershipStatus::Active->value)
            ->whereIn('users.id', $ids)
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'users.email'])
            ->map(fn (object $row) => [
                'accountId' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
            ])
            ->values()
            ->all();
    }
}
