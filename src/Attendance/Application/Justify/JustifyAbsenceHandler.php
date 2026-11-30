<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\Justify;

use AulaX\Attendance\Application\AttendanceAccess;
use AulaX\Attendance\Application\AttendanceAudit;
use AulaX\Attendance\Application\Port\AttendancePermissions;
use AulaX\Attendance\Application\Port\CalendarFacts;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Domain\AttendanceNotFound;
use AulaX\Attendance\Domain\AttendanceRecordId;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\JustificationReason;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;

/**
 * Post-hoc justification of a single Absent attendance entry by an authorized
 * attendance manager (SPEC-018 ASI-R03.1, R03.2, R03.4, R04.1, R04.4, R09.1).
 */
final readonly class JustifyAbsenceHandler
{
    private AttendanceAccess $access;

    public function __construct(
        private AttendanceSessionRepository $sessions,
        private CalendarFacts $calendar,
        private StructureFacts $structure,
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
    public function __invoke(JustifyAbsenceCommand $command): void
    {
        $actor = $this->access->resolveActor();

        if (! $actor->canManage) {
            throw new AuthorizationDenied('No tienes permiso para justificar inasistencias a posteriori.');
        }

        $reason = JustificationReason::of($command->reason);
        $recordId = AttendanceRecordId::fromInt($command->recordId);

        $this->transactions->run(function () use ($recordId, $reason, $actor): void {
            $found = $this->sessions->findByRecordId($recordId, forUpdate: true)
                ?? throw AttendanceNotFound::record();

            $session = $found['session'];
            $studentId = $found['studentId'];

            $year = $this->calendar->schoolYear($session->schoolYearId())
                ?? throw AttendanceNotFound::session();

            if ($year['status'] !== 'active') {
                throw BusinessRuleViolation::onField('record_id', 'No se pueden justificar inasistencias de un año escolar cerrado.');
            }

            $section = $this->structure->section($session->schoolYearId(), $session->sectionId())
                ?? throw AttendanceNotFound::section();

            $this->access->ensureCanManageInGrade($actor, $section['gradeCode']);

            $isClosedTerm = false;

            foreach ($year['terms'] as $term) {
                if ($term['number'] === $session->term() && $term['status'] === 'closed') {
                    $isClosedTerm = true;
                    break;
                }
            }

            $session->justifyStudent($studentId, $reason, $actor->accountId, $this->clock->now(), $isClosedTerm);
            $saved = $this->sessions->save($session);

            $this->audit->record(AttendanceAudit::absenceJustified($saved, $studentId, $reason, $isClosedTerm));
        });
    }
}
