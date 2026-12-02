<?php

declare(strict_types=1);

namespace AulaX\Ai\Infrastructure;

use AulaX\AcademicStructure\Application\MyAssignments\MyAssignmentsQuery;
use AulaX\AcademicStructure\Application\Overview\CoordinatedGradesQuery;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Domain\AiScopePolicy;
use AulaX\Shared\Domain\AuthorizationDenied;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Factory as Auth;

/**
 * Resolves the signed-in user's AI permissions, roles and academic scope from
 * Laravel Gate + AcademicStructure\Application queries (A-06, S-04).
 */
final readonly class GateAiAccess implements AiAccess
{
    private const array CHECKED_PERMISSIONS = [
        AiScopePolicy::PERMISSION_USE_AI,
        AiScopePolicy::PERMISSION_SEND_ANNOUNCEMENTS,
        AiScopePolicy::PERMISSION_CREATE_SUMMONS,
    ];

    public function __construct(
        private Gate $gate,
        private Auth $auth,
        private CoordinatedGradesQuery $coordinatedGrades,
        private MyAssignmentsQuery $myAssignments,
    ) {}

    public function policyFor(int $accountId): AiScopePolicy
    {
        $user = $this->auth->guard()->user();

        if ($user === null || (int) $user->getAuthIdentifier() !== $accountId) {
            return new AiScopePolicy([], []);
        }

        $permissions = array_values(array_filter(
            self::CHECKED_PERMISSIONS,
            fn (string $permission) => $this->gate->allows($permission),
        ));

        $roles = method_exists($user, 'getRoleNames')
            ? array_values($user->getRoleNames()->all())
            : [];

        $coordinated = [];

        if (in_array('Coordinador', $roles, true)) {
            try {
                $coordinated = ($this->coordinatedGrades)($accountId);
            } catch (AuthorizationDenied) {
                $coordinated = [];
            }
        }

        $guidedSectionIds = [];
        $teachingAssignments = [];

        if (in_array('Docente', $roles, true)) {
            $assignments = ($this->myAssignments)($accountId);
            $guidedSectionIds = array_values(array_map(fn (array $g) => (int) $g['sectionId'], $assignments->guiding));
            $teachingAssignments = array_values(array_map(fn (array $t) => [
                'sectionId' => (int) $t['sectionId'],
                'subjectId' => (int) $t['subjectId'],
            ], $assignments->teaching));
        }

        return new AiScopePolicy(
            permissions: $permissions,
            roles: $roles,
            coordinatedGrades: $coordinated,
            guidedSectionIds: $guidedSectionIds,
            teachingAssignments: $teachingAssignments,
        );
    }
}
