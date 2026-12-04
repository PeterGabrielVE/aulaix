<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Dashboard;

use AulaX\Billing\Application\DTO\ReminderDispatchResult;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingNotifierPort;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Shared\Domain\Clock;

/**
 * Dispatches payment reminders for overdue/pending balances via Notifications
 * with a 24-hour per-student cooldown (PAG-R07.2).
 */
final readonly class SendPaymentRemindersHandler
{
    public function __construct(
        private BillingAccess $access,
        private ChargeRepository $charges,
        private BillingSchoolContextPort $school,
        private BillingNotifierPort $notifier,
        private Clock $clock,
    ) {}

    public function __invoke(SendPaymentRemindersCommand $command): ReminderDispatchResult
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $today = $this->clock->now();
        $dateYmd = $today->format('Y-m-d');
        $allCharges = $this->charges->forSchoolYear($command->schoolYearId);

        /** @var array<int, array{balance: int, overdue: int}> $balances */
        $balances = [];

        foreach ($allCharges as $charge) {
            if (! $charge->status->isCollectible() || $charge->status === ChargeStatus::Voided) {
                continue;
            }

            $remaining = $charge->remaining()->cents;
            $bucket = $balances[$charge->studentId] ?? ['balance' => 0, 'overdue' => 0];
            $bucket['balance'] += $remaining;

            if ($charge->isOverdueOn($today)) {
                $bucket['overdue'] += $remaining;
            }

            $balances[$charge->studentId] = $bucket;
        }

        $targetIds = $command->studentIds !== null
            ? array_values(array_unique(array_filter($command->studentIds, fn (int $id) => ($balances[$id]['balance'] ?? 0) > 0)))
            : array_values(array_keys(array_filter($balances, fn (array $b) => $b['overdue'] > 0)));

        $notified = 0;
        $skippedCooldown = 0;
        $skippedNoRecipients = 0;

        foreach ($targetIds as $studentId) {
            if ($this->notifier->reminderSentToday($studentId, $dateYmd)) {
                $skippedCooldown++;
                continue;
            }

            $guardians = $this->school->guardiansOfStudent($studentId);

            if ($guardians === []) {
                $skippedNoRecipients++;
                continue;
            }

            $student = $this->school->studentSummary($studentId, $command->schoolYearId);
            $studentName = $student['fullName'] ?? "Estudiante #{$studentId}";
            $balanceUsd = MoneyUsd::fromCents($balances[$studentId]['balance'])->format();
            $overdueUsd = MoneyUsd::fromCents($balances[$studentId]['overdue'])->format();

            $body = $balances[$studentId]['overdue'] > 0
                ? "Recordatorio de pago para {$studentName}: saldo vencido de \$ {$overdueUsd} USD (saldo total \$ {$balanceUsd} USD). Puedes consultar el detalle y reportar tu pago en el portal."
                : "Recordatorio de pago para {$studentName}: saldo pendiente de \$ {$balanceUsd} USD. Puedes consultar el detalle y reportar tu pago en el portal.";

            $this->notifier->notify(
                title: 'Recordatorio de pago escolar',
                body: $body,
                actionUrl: "/mis-representados/{$studentId}/pagos",
                recipients: $guardians,
                sourceType: 'billing_reminder',
                sourceId: $studentId,
                dedupKey: "billing_reminder:{$studentId}:{$dateYmd}",
            );

            $notified++;
        }

        return new ReminderDispatchResult($notified, $skippedCooldown, $skippedNoRecipients);
    }
}

