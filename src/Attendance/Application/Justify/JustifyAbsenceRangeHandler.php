<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Justify;

use AulaX\Attendance\Application\AttendanceAccess;
use AulaX\Attendance\Application\AttendanceAudit;
use AulaX\Attendance\Application\Port\AttendancePermissions;
use AulaX\Attendance\Application\Port\CalendarFacts;
use AulaX\Attendance\Application\Port\RosterFacts;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Application\Port\StudentFacts;
use AulaX\Attendance\Domain\AttendanceNotFound;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\DateRange;
use AulaX\Attendance\Domain\JustificationReason;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;
use DateTimeImmutable;

/**
 * Justifies all existing Absent entries of a student across a date range
 * (up to 31 inclusive days) within the active school year and the manager's
 * grade scope, leaving Present/Late untouched and creating no new entries
 * (SPEC-018 ASI-R03.2, R03.3, R03.4, R04.1, R04.4, R09.1).
 */
final readonly class JustifyAbsenceRangeHandler
{
    private AttendanceAccess $access;

    public function __construct(
        private AttendanceSessionRepository $sessions,
        private CalendarFacts $calendar,
        private StructureFacts $structure,
        private RosterFacts $roster,
        private StudentFacts $students,
        AttendancePermissions $permissions,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {
        $this->access = new AttendanceAccess($permissions, $structure);
    }

    /**
     * @throws AttendanceNotFound
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     */
    public function __invoke(JustifyAbsenceRangeCommand $command): JustifiedRangeResult
    {
        $actor = $this->access->resolveActor();

        if (! $actor->canManage) {
            throw new AuthorizationDenied('No tienes permiso para justificar inasistencias por rango.');
        }

        $reason = JustificationReason::of($command->reason);
        $range = DateRange::of(new DateTimeImmutable($command->from), new DateTimeImmutable($command->to));

        $year = $this->calendar->schoolYear($command->schoolYearId)
            ?? throw AttendanceNotFound::session();

        if ($year['status'] !== 'active') {
            throw BusinessRuleViolation::onField('from', 'Solo se pueden justificar inasistencias dentro del año escolar activo.');
        }

        if ($range->fromDate() < $year['startsOn'] || $range->toDate() > $year['endsOn']) {
            throw BusinessRuleViolation::onField('from', 'El rango de fechas debe estar dentro del año escolar activo.');
        }

        if ($this->students->find($command->studentId) === null) {
            throw AttendanceNotFound::student();
        }

        $placements = $this->roster->studentPlacementsInYear($command->schoolYearId, $command->studentId);
        $hasAuthorizedPlacement = false;

        foreach ($placements as $placement) {
            if ($this->access->policy()->canManageInGrade($actor, $placement['gradeCode'])) {
                $hasAuthorizedPlacement = true;
                break;
            }
        }

        if (! $hasAuthorizedPlacement) {
            throw new AuthorizationDenied('No tienes permiso para gestionar justificaciones de ese estudiante.');
        }

        $sectionsById = [];

        foreach ($this->structure->sectionsOf($command->schoolYearId) as $section) {
            $sectionsById[$section['id']] = $section;
        }

        $termStatuses = [];

        foreach ($year['terms'] as $term) {
            $termStatuses[$term['number']] = $term['status'];
        }

        $now = $this->clock->now();

        return $this->transactions->run(function () use ($command, $range, $reason, $actor, $sectionsById, $termStatuses, $now): JustifiedRangeResult {
            $sessions = $this->sessions->findForStudentInRange(
                $command->schoolYearId,
                $command->studentId,
                $range,
                forUpdate: true,
            );

            $updatedCount = 0;
            $closedTermCount = 0;

            foreach ($sessions as $session) {
                $section = $sectionsById[$session->sectionId()] ?? null;

                if ($section === null || ! $this->access->policy()->canManageInGrade($actor, $section['gradeCode'])) {
                    continue;
                }

                $isClosedTerm = ($termStatuses[$session->term()] ?? null) === 'closed';

                if ($session->justifyStudentIfAbsent($command->studentId, $reason, $actor->accountId, $now, $isClosedTerm)) {
                    $this->sessions->save($session);
                    $updatedCount++;

                    if ($isClosedTerm) {
                        $closedTermCount++;
                    }
                }
            }

            if ($updatedCount > 0) {
                $this->audit->record(AttendanceAudit::absencesJustifiedRange(
                    studentId: $command->studentId,
                    schoolYearId: $command->schoolYearId,
                    range: $range,
                    updatedCount: $updatedCount,
                    closedTermCount: $closedTermCount,
                    reason: $reason,
                ));
            }

            return new JustifiedRangeResult($updatedCount, $closedTermCount);
        });
    }
}
