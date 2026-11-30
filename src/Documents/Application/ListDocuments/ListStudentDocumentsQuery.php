<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\ListDocuments;

use AulaX\Documents\Application\DocumentAccess;
use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\Port\AcademicFacts;
use AulaX\Documents\Application\Port\DocumentHistoryDirectory;
use AulaX\Documents\Application\Port\DocumentPermissions;
use AulaX\Documents\Application\Port\InstitutionFacts;
use AulaX\Documents\Application\Port\StudentRecordFacts;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\Clock;

/**
 * Document history and issuance context for a single student's record
 * (SPEC-012 DOC-R05.3, R05.5, R08.2 – R08.4, R10.3).
 */
final readonly class ListStudentDocumentsQuery
{
    private DocumentAccess $access;

    public function __construct(
        private DocumentHistoryDirectory $history,
        private InstitutionFacts $institution,
        private AcademicFacts $academic,
        private StudentRecordFacts $students,
        private DocumentPermissions $permissions,
        private Clock $clock,
    ) {
        $this->access = new DocumentAccess($permissions, $academic);
    }

    /**
     * @throws AuthorizationDenied
     * @throws DocumentNotFound
     */
    public function __invoke(int $studentId): StudentDocumentsView
    {
        $actorId = $this->access->ensureCanIssue();
        $student = $this->students->student($studentId) ?? throw DocumentNotFound::create('Ese estudiante no existe.');
        $enrollments = $this->students->enrollmentsOf($studentId);
        $gradeCodes = array_values(array_unique(array_map(fn (array $enrollment) => $enrollment['gradeCode'], $enrollments)));

        $this->access->ensureCanAccessAnyGrade($actorId, $gradeCodes);
        $allowedGrades = $this->access->allowedGradesFor($actorId);

        return new StudentDocumentsView(
            studentId: $studentId,
            documents: $this->history->forStudent($studentId, $allowedGrades, $this->clock->now()),
            missingNotices: $this->institution->missingNotices(),
            enrollments: $allowedGrades === null
                ? $enrollments
                : array_values(array_filter($enrollments, fn (array $enrollment) => in_array($enrollment['gradeCode'], $allowedGrades, true))),
            hasWithdrawal: $student['latestWithdrawalDate'] !== null,
        );
    }
}
