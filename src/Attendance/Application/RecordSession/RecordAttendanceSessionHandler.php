<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\RecordSession;

use AulaX\Attendance\Application\AttendanceAccess;
use AulaX\Attendance\Application\AttendanceAudit;
use AulaX\Attendance\Application\AttendanceRecordedHooks;
use AulaX\Attendance\Application\Port\AttendancePermissions;
use AulaX\Attendance\Application\Port\CalendarFacts;
use AulaX\Attendance\Application\Port\RosterFacts;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceNotFound;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\AttendanceStatus;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;
use DateTimeImmutable;

/**
 * Atomically records or updates an attendance session in an open term — or,
 * for authorized attendance managers with a mandatory audited reason, in a
 * closed term of an active school year (SPEC-018 ASI-R01, R02, R04, R08, R09).
 */
final readonly class RecordAttendanceSessionHandler
{
    private AttendanceAccess $access;

    public function __construct(
        private AttendanceSessionRepository $sessions,
        private CalendarFacts $calendar,
        private StructureFacts $structure,
        private RosterFacts $roster,
        AttendancePermissions $permissions,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
        private AttendanceRecordedHooks $recordedHooks = new AttendanceRecordedHooks([]),
    ) {
        $this->access = new AttendanceAccess($permissions, $structure);
    }

    /**
     * @throws AttendanceNotFound
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     */
    public function __invoke(RecordAttendanceSessionCommand $command): RecordedSessionView
    {
        $actor = $this->access->resolveActor();

        $year = $this->calendar->schoolYear($command->schoolYearId)
            ?? throw AttendanceNotFound::section();

        if ($year['status'] === 'closed') {
            throw BusinessRuleViolation::onField('occurred_on', 'No se puede registrar ni modificar asistencia de un año escolar cerrado.');
        }

        if ($year['status'] !== 'active') {
            throw BusinessRuleViolation::onField('occurred_on', 'Solo se puede registrar asistencia en el año escolar activo.');
        }

        $section = $this->structure->section($command->schoolYearId, $command->sectionId)
            ?? throw AttendanceNotFound::section();

        $mode = AttendanceMode::forLevel($section['level']);

        if ($mode === AttendanceMode::Daily && $command->subjectId !== null) {
            throw BusinessRuleViolation::onField('subject_id', 'En Educación Inicial y Primaria el pase de lista es diario por sección y no lleva materia.');
        }

        if ($mode === AttendanceMode::BySubject) {
            if ($command->subjectId === null || $command->subjectId <= 0) {
                throw BusinessRuleViolation::onField('subject_id', 'En Media General debes indicar la materia del pase de lista.');
            }

            $curriculum = $this->structure->curriculumOf($command->schoolYearId, $section['gradeCode']);

            if (! in_array($command->subjectId, $curriculum, true)) {
                throw BusinessRuleViolation::onField('subject_id', 'La materia indicada no pertenece al pensum de esta sección.');
            }
        }

        $date = new DateTimeImmutable($command->occurredOn);
        $dateString = $date->format('Y-m-d');
        $now = $this->clock->now();

        if ($dateString > $now->format('Y-m-d')) {
            throw BusinessRuleViolation::onField('occurred_on', 'No se puede registrar asistencia para una fecha futura.');
        }

        $term = null;

        foreach ($year['terms'] as $candidate) {
            if ($dateString >= $candidate['startsOn'] && $dateString <= $candidate['endsOn']) {
                $term = $candidate;
                break;
            }
        }

        if ($term === null) {
            throw BusinessRuleViolation::onField('occurred_on', 'La fecha indicada no corresponde a ningún lapso del año escolar activo.');
        }

        if ($term['status'] === 'pending') {
            throw BusinessRuleViolation::onField('occurred_on', 'El lapso correspondiente a la fecha indicada todavía no está abierto.');
        }

        $isClosedTerm = $term['status'] === 'closed';

        if ($isClosedTerm) {
            $this->access->ensureCanEditClosedTerm($actor, $section['gradeCode']);
        } else {
            $this->access->ensureCanRecordIn($actor, $command->sectionId, $section['gradeCode'], $mode, $command->subjectId);
        }

        $eligibleIds = array_flip($this->roster->eligibleStudentIdsOnDate($command->schoolYearId, $command->sectionId, $dateString));
        $parsedEntries = [];

        foreach ($command->entries as $entry) {
            $studentId = $entry['studentId'];

            if (! isset($eligibleIds[$studentId])) {
                throw BusinessRuleViolation::onField('entries', 'Todos los estudiantes deben tener inscripción vigente en esta sección para la fecha indicada.');
            }

            $parsedEntries[] = [
                'studentId' => $studentId,
                'status' => AttendanceStatus::fromInput($entry['status']),
                'note' => $entry['note'],
            ];
        }

        return $this->transactions->run(function () use ($command, $section, $mode, $term, $date, $parsedEntries, $actor, $now, $isClosedTerm): RecordedSessionView {
            $existing = $this->sessions->findByKey($command->sectionId, $command->subjectId, $date, forUpdate: true);
            $wasUpdated = $existing !== null;

            if ($existing === null) {
                $session = AttendanceSession::record(
                    schoolYearId: $command->schoolYearId,
                    term: $term['number'],
                    sectionId: $command->sectionId,
                    mode: $mode,
                    subjectId: $command->subjectId,
                    occurredOn: $date,
                    rawEntries: $parsedEntries,
                    actorId: $actor->accountId,
                    now: $now,
                    isClosedTerm: $isClosedTerm,
                    rawCorrectionReason: $command->correctionReason,
                );
            } else {
                $existing->updateEntries(
                    rawEntries: $parsedEntries,
                    actorId: $actor->accountId,
                    now: $now,
                    isClosedTerm: $isClosedTerm,
                    rawCorrectionReason: $command->correctionReason,
                );
                $session = $existing;
            }

            $saved = $this->sessions->save($session);

            if ($isClosedTerm) {
                $this->audit->record(AttendanceAudit::closedTermCorrected(
                    $saved,
                    $wasUpdated,
                    (string) $saved->closedTermCorrectionReason()?->value,
                ));
            } else {
                $this->audit->record(AttendanceAudit::sessionRecorded($saved, $wasUpdated));
            }

            $this->recordedHooks->notify(
                schoolYearId: $command->schoolYearId,
                term: $saved->term(),
                sectionId: $command->sectionId,
                gradeCode: $section['gradeCode'],
                studentIds: array_values(array_map(fn (array $row) => $row['studentId'], $parsedEntries)),
            );

            return new RecordedSessionView(
                sessionId: (int) $saved->id()?->value,
                term: $saved->term(),
                occurredOn: $saved->occurredOnDate(),
                wasUpdated: $wasUpdated,
                wasClosedTermCorrection: $isClosedTerm,
                totalRecorded: count($saved->entries()),
            );
        });
    }
}
