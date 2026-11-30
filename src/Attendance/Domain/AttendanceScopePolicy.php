<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

/**
 * Fine-grained authorization rules for Attendance (constitution S-04,
 * SPEC-018 ASI-R04.1, ASI-R08.2 – R08.5):
 *  - Administrador / Director (full scope): all sections & subjects.
 *  - Coordinador (without full scope): restricted to coordinated grades.
 *  - Docente (without full scope or coordinator):
 *      - record/edit open term: guided sections in Inicial/Primaria, taught
 *        (section, subject) in Media General;
 *      - read-only summary: also guided sections in Media General (Q6).
 *  - Closed-term writes and post-hoc justifications require `gestionar-asistencia`
 *    within the actor's grade scope.
 */
final readonly class AttendanceScopePolicy
{
    public function canRecordIn(
        AttendanceActorScope $actor,
        int $sectionId,
        string $gradeCode,
        AttendanceMode $mode,
        ?int $subjectId,
    ): bool {
        if (! $actor->canRecord && ! $actor->canManage) {
            return false;
        }

        if ($actor->isInstitutionWide) {
            return true;
        }

        if ($actor->isCoordinator) {
            return $actor->coordinatesGrade($gradeCode);
        }

        if ($mode === AttendanceMode::Daily) {
            return $actor->guidesSection($sectionId);
        }

        return $subjectId !== null && $actor->teaches($sectionId, $subjectId);
    }

    public function canManageInGrade(AttendanceActorScope $actor, string $gradeCode): bool
    {
        if (! $actor->canManage) {
            return false;
        }

        if ($actor->isInstitutionWide) {
            return true;
        }

        if ($actor->isCoordinator) {
            return $actor->coordinatesGrade($gradeCode);
        }

        // Individual non-coordinator member granted gestionar-asistencia person-by-person.
        return true;
    }

    public function canEditClosedTerm(
        AttendanceActorScope $actor,
        string $gradeCode,
    ): bool {
        return $this->canManageInGrade($actor, $gradeCode);
    }

    public function canViewSection(
        AttendanceActorScope $actor,
        int $sectionId,
        string $gradeCode,
        AttendanceMode $mode,
    ): bool {
        if (! $actor->hasAnyAttendanceAccess()) {
            return false;
        }

        if ($actor->isInstitutionWide) {
            return true;
        }

        if ($actor->isCoordinator) {
            return $actor->coordinatesGrade($gradeCode);
        }

        if ($actor->guidesSection($sectionId)) {
            return true;
        }

        return $mode === AttendanceMode::BySubject && $actor->teachesAnyInSection($sectionId);
    }

    public function canViewSheet(
        AttendanceActorScope $actor,
        int $sectionId,
        string $gradeCode,
        AttendanceMode $mode,
        ?int $subjectId,
    ): bool {
        if ($this->canRecordIn($actor, $sectionId, $gradeCode, $mode, $subjectId)) {
            return true;
        }

        // Media General homeroom guide may inspect subjects of their guided
        // section in read-only mode (ASI-R08.2, Q6).
        return $actor->hasAnyAttendanceAccess()
            && $mode === AttendanceMode::BySubject
            && $actor->guidesSection($sectionId);
    }
}
