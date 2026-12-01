<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Summons;

use AulaX\Audit\Application\AuditTrail;
use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\NotificationAudit;
use AulaX\Notifications\Domain\NotificationNotFound;
use AulaX\Notifications\Domain\SummonsId;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Notifications\Domain\SummonsStatus;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;

/**
 * Closes a non-final summons as attended or no_show with optional meeting
 * notes and writes the immutable audit entry (SPEC-019 NOT-R05.3, R05.5, R07.3).
 */
final readonly class CloseSummonsHandler
{
    public function __construct(
        private SummonsRepository $summons,
        private NotificationAccess $access,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(CloseSummonsCommand $command): void
    {
        $actor = $this->access->resolveActor();
        $outcome = SummonsStatus::tryFrom(trim($command->outcome));

        if ($outcome === null) {
            throw BusinessRuleViolation::onField('outcome', 'El cierre debe ser «asistió» o «no asistió».');
        }

        $this->transactions->run(function () use ($command, $actor, $outcome): void {
            $summons = $this->summons->findById(SummonsId::fromInt($command->summonsId), forUpdate: true);

            if ($summons === null) {
                throw NotificationNotFound::summons();
            }

            $this->access->ensureCanManageSummons($actor, $summons);
            $summons->close($outcome, $command->outcomeNotes, $actor->accountId, $this->clock->now());

            $this->summons->save($summons);
            $this->audit->record(NotificationAudit::summonsClosed($summons));
        });
    }
}
