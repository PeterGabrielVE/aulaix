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
 * Cancels an open summons with a mandatory reason, audits the cancellation
 * and notifies legal guardians (SPEC-019 NOT-R05.4, R05.5, R07.3).
 */
final readonly class CancelSummonsHandler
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

    public function __invoke(CancelSummonsCommand $command): void
    {
        $actor = $this->access->resolveActor();

        $this->transactions->run(function () use ($command, $actor): void {
            $summons = $this->summons->findById(SummonsId::fromInt($command->summonsId), forUpdate: true);

            if ($summons === null) {
                throw NotificationNotFound::summons();
            }

            $this->access->ensureCanManageSummons($actor, $summons);
            $summons->cancel($command->reason, $actor->accountId, $this->clock->now());

            $this->summons->save($summons);
            $this->audit->record(NotificationAudit::summonsCancelled($summons));

            $studentInfo = $this->audience->studentIdentities([$summons->studentId()])[$summons->studentId()] ?? null;
            $studentName = $studentInfo['fullName'] ?? "Estudiante #{$summons->studentId()}";
            $legalGuardians = $this->audience->guardiansOfStudents([$summons->studentId()], onlyLegal: true);

            $this->dispatcher->dispatch(
                category: NotificationCategory::Summons,
                title: "Citación cancelada: {$studentName}",
                body: "La citación prevista para el {$summons->scheduledAt()->format('d/m/Y H:i')} fue cancelada. Motivo: {$summons->cancelReason()}",
                actionUrl: '/citaciones',
                recipients: $legalGuardians,
                sourceType: 'summons',
                sourceId: (int) $summons->id()?->value,
            );
        });
    }
}
