<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationNotFound;
use AulaX\Notifications\Domain\SummonsId;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;

/**
 * Allows a student's linked guardian to confirm attendance for a pending
 * summons and notifies the issuing staff member (SPEC-019 NOT-R05.1, R05.2, R05.5).
 */
final readonly class ConfirmSummonsHandler
{
    public function __construct(
        private SummonsRepository $summons,
        private AudienceDirectory $audience,
        private NotificationAccess $access,
        private DispatchNotificationService $dispatcher,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(int $summonsId): void
    {
        $actor = $this->access->resolveActor();

        $this->transactions->run(function () use ($summonsId, $actor): void {
            $summons = $this->summons->findById(SummonsId::fromInt($summonsId), forUpdate: true);

            if ($summons === null) {
                throw NotificationNotFound::summons();
            }

            $this->access->ensureCanRespondAsGuardian($actor, $summons);
            $summons->confirm($actor->accountId, $this->clock->now());
            $this->summons->save($summons);

            $issuer = $this->audience->staffByAccountIds([$summons->createdBy()]);
            $studentInfo = $this->audience->studentIdentities([$summons->studentId()])[$summons->studentId()] ?? null;
            $studentName = $studentInfo['fullName'] ?? "Estudiante #{$summons->studentId()}";

            $this->dispatcher->dispatch(
                category: NotificationCategory::Summons,
                title: "Asistencia confirmada: {$studentName}",
                body: "El representante confirmó su asistencia a la citación del {$summons->scheduledAt()->format('d/m/Y H:i')}.",
                actionUrl: '/citaciones',
                recipients: array_values($issuer),
                sourceType: 'summons',
                sourceId: (int) $summons->id()?->value,
            );
        });
    }
}
