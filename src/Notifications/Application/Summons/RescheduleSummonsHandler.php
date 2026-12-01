<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use AulaX\Audit\Application\AuditTrail;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\NotificationAudit;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationNotFound;
use AulaX\Notifications\Domain\SummonsId;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;

/**
 * Reschedules an open summons to a new future date/time, audits the change and
 * notifies legal guardians (SPEC-019 NOT-R04.5, R05.5, R07.3).
 */
final readonly class RescheduleSummonsHandler
{
    public function __construct(
        private SummonsRepository $summons,
        private AudienceDirectory $audience,
        private NotificationAccess $access,
        private DispatchNotificationService $dispatcher,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(RescheduleSummonsCommand $command): void
    {
        $actor = $this->access->resolveActor();

        $this->transactions->run(function () use ($command, $actor): void {
            $summons = $this->summons->findById(SummonsId::fromInt($command->summonsId), forUpdate: true);

            if ($summons === null) {
                throw NotificationNotFound::summons();
            }

            $this->access->ensureCanManageSummons($actor, $summons);

            $previousScheduledAt = $summons->scheduledAt()->format('c');
            $cleanReason = $summons->reschedule(
                newScheduledAt: $command->newScheduledAt,
                newLocation: $command->newLocation,
                reason: $command->reason,
                now: $this->clock->now(),
            );

            $this->summons->save($summons);
            $this->audit->record(NotificationAudit::summonsRescheduled($summons, $previousScheduledAt, $cleanReason));

            $studentInfo = $this->audience->studentIdentities([$summons->studentId()])[$summons->studentId()] ?? null;
            $studentName = $studentInfo['fullName'] ?? "Estudiante #{$summons->studentId()}";
            $legalGuardians = $this->audience->guardiansOfStudents([$summons->studentId()], onlyLegal: true);
            $dateText = $summons->scheduledAt()->format('d/m/Y H:i');

            $this->dispatcher->dispatch(
                category: NotificationCategory::Summons,
                title: "Citación reprogramada: {$studentName}",
                body: "La citación fue reprogramada para el {$dateText} en {$summons->location()}. Motivo: {$cleanReason}",
                actionUrl: '/citaciones',
                recipients: $legalGuardians,
                sourceType: 'summons',
                sourceId: (int) $summons->id()?->value,
            );
        });
    }
}
