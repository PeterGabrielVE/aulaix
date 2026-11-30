<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Sheet;

use AulaX\Attendance\Application\AttendanceAccess;
use AulaX\Attendance\Application\Port\AttendancePermissions;
use AulaX\Attendance\Application\Port\CalendarFacts;
use AulaX\Attendance\Application\Port\RosterFacts;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Application\Port\StudentFacts;
use AulaX\Attendance\Application\Port\SubjectFacts;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceNotFound;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;
use DateTimeImmutable;

/**
 * Loads the roll-call sheet for a section (and curriculum subject in Media
 * General) on a date, preloading eligible students with Present defaults or
 * saved statuses (SPEC-018 ASI-R01.1 – R01.4, R04.1, R04.4, R08.2 – R08.5).
 */
final readonly class LoadAttendanceSheetQuery
{
    private AttendanceAccess $access;

    public function __construct(
        private AttendanceSessionRepository $sessions,
        private CalendarFacts $calendar,
        private StructureFacts $structure,
        private RosterFacts $roster,
        private StudentFacts $students,
        private SubjectFacts $subjects,
        AttendancePermissions $permissions,
        private Clock $clock,
    ) {
        $this->access = new AttendanceAccess($permissions, $structure);
    }

    /**
     * @throws AttendanceNotFound
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     */
    public function __invoke(
        int $schoolYearId,
        int $sectionId,
        string $occurredOn,
        ?int $subjectId = null,
    ): AttendanceSheetView {
        $actor = $this->access->resolveActor();

        $year = $this->calendar->schoolYear($schoolYearId)
            ?? throw AttendanceNotFound::section();
        $section = $this->structure->section($schoolYearId, $sectionId)
            ?? throw AttendanceNotFound::section();

        $mode = AttendanceMode::forLevel($section['level']);

        if ($mode === AttendanceMode::Daily && $subjectId !== null) {
            throw BusinessRuleViolation::onField('subject_id', 'En Educación Inicial y Primaria el pase de lista es diario por sección y no lleva materia.');
        }

        if ($mode === AttendanceMode::BySubject) {
            if ($subjectId === null || $subjectId <= 0) {
                throw BusinessRuleViolation::onField('subject_id', 'En Media General debes indicar la materia del pase de lista.');
            }

            $curriculum = $this->structure->curriculumOf($schoolYearId, $section['gradeCode']);

            if (! in_array($subjectId, $curriculum, true)) {
                throw BusinessRuleViolation::onField('subject_id', 'La materia indicada no pertenece al pensum de esta sección.');
            }
        }

        $this->access->ensureCanViewSheet($actor, $sectionId, $section['gradeCode'], $mode, $subjectId);

        $date = new DateTimeImmutable($occurredOn);
        $dateString = $date->format('Y-m-d');
        $today = $this->clock->now()->format('Y-m-d');

        $term = null;

        foreach ($year['terms'] as $candidate) {
            if ($dateString >= $candidate['startsOn'] && $dateString <= $candidate['endsOn']) {
                $term = $candidate;
                break;
            }
        }
        $existing = $this->sessions->findByKey($sectionId, $subjectId, $date);

        $eligibleIds = $this->roster->eligibleStudentIdsOnDate($schoolYearId, $sectionId, $dateString);
        $allStudentIds = $eligibleIds;

        if ($existing !== null) {
            foreach ($existing->entries() as $entry) {
                $allStudentIds[] = $entry->studentId;
            }
        }

        $allStudentIds = array_values(array_unique($allStudentIds));
        $studentMap = $this->students->byIds($allStudentIds);

        $rows = [];

        foreach ($studentMap as $studentId => $student) {
            $saved = $existing?->entryFor($studentId);

            $rows[] = new SheetRowView(
                studentId: $studentId,
                fullName: $student['fullName'],
                identification: $student['identification'],
                status: $saved !== null ? $saved->status->value : AttendanceStatus::Present->value,
                note: $saved?->note->value,
                recordId: $saved?->id?->value,
                previouslyRecorded: $saved !== null,
            );
        }

        $canRecordScope = $this->access->policy()->canRecordIn($actor, $sectionId, $section['gradeCode'], $mode, $subjectId);
        $canEditClosedTerm = $this->access->policy()->canEditClosedTerm($actor, $section['gradeCode']);

        [$canEdit, $requiresCorrectionReason, $readOnlyMessage] = $this->editability(
            yearStatus: $year['status'],
            term: $term,
            isFuture: $dateString > $today,
            canRecordScope: $canRecordScope,
            canEditClosedTerm: $canEditClosedTerm,
        );

        $subjectName = $subjectId !== null ? ($this->subjects->namesByIds([$subjectId])[$subjectId] ?? null) : null;

        return new AttendanceSheetView(
            schoolYearId: $year['id'],
            schoolYearName: $year['name'],
            schoolYearStatus: $year['status'],
            sectionId: $section['id'],
            gradeCode: $section['gradeCode'],
            gradeName: $section['gradeName'],
            level: $section['level'],
            sectionLetter: $section['letter'],
            mode: $mode->value,
            subjectId: $subjectId,
            subjectName: $subjectName,
            occurredOn: $dateString,
            term: $term['number'] ?? $existing?->term(),
            termStatus: $term['status'] ?? null,
            sessionId: $existing?->id()?->value,
            alreadyRecorded: $existing !== null,
            canEdit: $canEdit,
            requiresCorrectionReason: $requiresCorrectionReason,
            closedTermCorrectionReason: $existing?->closedTermCorrectionReason()?->value,
            readOnlyMessage: $readOnlyMessage,
            rows: $rows,
        );
    }

    /**
     * @param  ?array{number: int, startsOn: string, endsOn: string, status: string}  $term
     * @return array{0: bool, 1: bool, 2: ?string}
     */
    private function editability(
        string $yearStatus,
        ?array $term,
        bool $isFuture,
        bool $canRecordScope,
        bool $canEditClosedTerm,
    ): array {
        if ($yearStatus !== 'active') {
            return [false, false, 'El año escolar no está activo; esta planilla es solo de consulta.'];
        }

        if ($isFuture) {
            return [false, false, 'No se puede registrar asistencia para fechas futuras.'];
        }

        if ($term === null) {
            return [false, false, 'La fecha elegida está fuera del rango de los lapsos del año escolar.'];
        }

        if ($term['status'] === 'pending') {
            return [false, false, 'El lapso correspondiente a esta fecha todavía no está abierto.'];
        }

        if ($term['status'] === 'closed') {
            if ($canEditClosedTerm) {
                return [true, true, null];
            }

            return [false, false, 'Este lapso está cerrado; solo un gestor de asistencia puede realizar correcciones.'];
        }

        if (! $canRecordScope) {
            return [false, false, 'Solo tienes acceso de consulta sobre esta sección o materia.'];
        }

        return [true, false, null];
    }
}
