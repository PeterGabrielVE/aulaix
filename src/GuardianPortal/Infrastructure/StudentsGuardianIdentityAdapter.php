<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Infrastructure;

use AulaX\GuardianPortal\Application\Port\GuardianIdentityPort;
use AulaX\Students\Application\Correction\CorrectionView;
use AulaX\Students\Application\Correction\GuardianCorrectionsQuery;
use AulaX\Students\Application\GuardianPortal\GuardianStudentsQuery;
use AulaX\Students\Application\GuardianPortal\ShowRepresentedStudentQuery;
use AulaX\Students\Application\ListStudents\StudentListItem;
use AulaX\Students\Application\ShowStudent\GuardianLinkView;

/**
 * Bridges GuardianPortal to Students\Application strictly without health data
 * or private contact details of other guardians (ADR 0009, A-06, EST-R08.3).
 */
final readonly class StudentsGuardianIdentityAdapter implements GuardianIdentityPort
{
    public function __construct(
        private GuardianStudentsQuery $students,
        private ShowRepresentedStudentQuery $showStudent,
        private GuardianCorrectionsQuery $corrections,
    ) {}

    public function representedStudents(int $accountId): array
    {
        return array_map(fn (StudentListItem $student) => [
            'id' => $student->id,
            'fullName' => $student->fullName,
            'identification' => $student->identification,
            'status' => $student->status,
        ], ($this->students)($accountId));
    }

    public function representedStudentProfile(int $accountId, int $studentId): array
    {
        $view = ($this->showStudent)($accountId, $studentId);

        return [
            'id' => $view->id,
            'givenNames' => $view->givenNames,
            'familyNames' => $view->familyNames,
            'sex' => $view->sex,
            'birthDate' => $view->birthDate,
            'nationality' => $view->nationality,
            'identificationType' => $view->identificationType,
            'identification' => $view->identification,
            'address' => $view->address,
            'emergencyPhone' => $view->emergencyPhone,
            'status' => $view->status,
            'guardians' => array_map(fn (GuardianLinkView $guardian) => [
                'name' => "{$guardian->givenNames} {$guardian->familyNames}",
                'relationship' => $guardian->relationship,
                'isLegal' => $guardian->isLegal,
            ], $view->guardians),
        ];
    }

    public function correctionsOf(int $accountId): array
    {
        return array_map(fn (CorrectionView $correction) => [
            'id' => $correction->id,
            'guardianName' => $correction->guardianName,
            'studentName' => $correction->studentName,
            'text' => $correction->text,
            'status' => $correction->status,
            'submittedOn' => $correction->submittedOn,
        ], ($this->corrections)($accountId));
    }
}
