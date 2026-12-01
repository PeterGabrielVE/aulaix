<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use AulaX\Audit\Application\AuditTrail;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\NotificationAudit;
use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsId;
use AulaX\Notifications\Domain\SummonsReason;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;

/**
 * Creates a formal summons for a student's legal guardian(s), writes the audit
 * entry and dispatches inbox + queued email notifications
 * (SPEC-019 NOT-R04.1 – R04.4, R07.3).
 */
final readonly class CreateSummonsHandler
{
    public function __construct(
        private SummonsRepository $summons,
        private AcademicScopeFacts $academic,
        private AudienceDirectory $audience,
        private NotificationAccess $access,
        private DispatchNotificationService $dispatcher,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(CreateSummonsCommand $command): SummonsId
    {
        $actor = $this->access->resolveActor();
        $placement = $this->academic->activeStudentPlacement($command->studentId);

        if ($placement === null) {
            throw BusinessRuleViolation::onField('student_id', 'El estudiante no tiene una inscripción activa en el año escolar actual.');
        }

        $this->access->ensureCanCreateSummonsFor($actor, $placement['sectionId'], $placement['gradeCode']);

        $legalGuardians = $this->audience->guardiansOfStudents([$command->studentId], onlyLegal: true);

        if ($legalGuardians === []) {
            throw BusinessRuleViolation::onField('student_id', 'El estudiante no tiene un representante legal registrado para recibir citaciones.');
        }

        $reason = SummonsReason::fromInput($command->reasonCategory);
        $studentInfo = $this->audience->studentIdentities([$command->studentId])[$command->studentId] ?? null;
        $studentName = $studentInfo['fullName'] ?? "Estudiante #{$command->studentId}";

        return $this->transactions->run(function () use ($command, $actor, $placement, $reason, $legalGuardians, $studentName): SummonsId {
            $summons = Summons::create(
                studentId: $command->studentId,
                schoolYearId: $placement['schoolYearId'],
                sectionId: $placement['sectionId'],
                gradeCode: $placement['gradeCode'],
                createdBy: $actor->accountId,
                scheduledAt: $command->scheduledAt,
                location: $command->location,
                reasonCategory: $reason,
                detail: $command->detail,
                now: $this->clock->now(),
            );

            $summonsId = $this->summons->save($summons);
            $this->audit->record(NotificationAudit::summonsCreated($summons, $summonsId->value));

            $dateText = $summons->scheduledAt()->format('d/m/Y H:i');
            $this->dispatcher->dispatch(
                category: NotificationCategory::Summons,
                title: "Nueva citación escolar: {$studentName}",
                body: "Se solicita su presencia el {$dateText} en {$summons->location()} ({$reason->label()}). Detalle: {$summons->detail()}",
                actionUrl: '/citaciones',
                recipients: $legalGuardians,
                sourceType: 'summons',
                sourceId: $summonsId->value,
            );

            return $summonsId;
        });
    }
}
