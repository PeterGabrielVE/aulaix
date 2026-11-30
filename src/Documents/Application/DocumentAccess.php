<?php

declare(strict_types=1);

namespace AulaX\Documents\Application;

use AulaX\Documents\Application\Port\AcademicFacts;
use AulaX\Documents\Application\Port\DocumentPermissions;
use AulaX\Documents\Domain\DocumentScopePolicy;
use AulaX\Shared\Domain\AuthorizationDenied;

/**
 * Two-layer authorization guard inside every Documents use case (S-04,
 * DOC-R08.2, R08.3, NF01): requires `emitir-documentos` and enforces
 * Coordinator grade scope via DocumentScopePolicy.
 */
final readonly class DocumentAccess
{
    private DocumentScopePolicy $policy;

    public function __construct(
        private DocumentPermissions $permissions,
        private AcademicFacts $academic,
    ) {
        $this->policy = new DocumentScopePolicy;
    }

    /**
     * @throws AuthorizationDenied
     */
    public function ensureCanIssue(): int
    {
        $accountId = $this->permissions->currentAccountId();

        if ($accountId === null || ! $this->permissions->canIssue()) {
            throw new AuthorizationDenied('No tienes permiso para emitir ni gestionar documentos.');
        }

        return $accountId;
    }

    /**
     * @throws DocumentNotFound
     */
    public function ensureCanAccessGrade(int $actorId, string $gradeCode): void
    {
        if ($this->permissions->hasFullScope()) {
            return;
        }

        $grades = $this->academic->coordinatedGrades($actorId);

        if (! $this->policy->canAccessGrade(false, $grades, $gradeCode)) {
            throw DocumentNotFound::create();
        }
    }

    /**
     * @param  list<string>  $studentGradeCodes
     *
     * @throws DocumentNotFound
     */
    public function ensureCanAccessAnyGrade(int $actorId, array $studentGradeCodes): void
    {
        if ($this->permissions->hasFullScope()) {
            return;
        }

        $grades = $this->academic->coordinatedGrades($actorId);

        if (! $this->policy->canAccessAnyGrade(false, $grades, $studentGradeCodes)) {
            throw DocumentNotFound::create();
        }
    }

    /**
     * Null means full institution scope; a list restricts queries to the
     * Coordinator's grades.
     *
     * @return ?list<string>
     */
    public function allowedGradesFor(int $actorId): ?array
    {
        if ($this->permissions->hasFullScope()) {
            return null;
        }

        return $this->academic->coordinatedGrades($actorId);
    }
}
