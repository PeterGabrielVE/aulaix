<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Dashboard;

use AulaX\Billing\Application\DTO\BillingDashboardView;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\Currency;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\MoneyVes;
use AulaX\Shared\Domain\Clock;

final readonly class ShowBillingDashboardQuery
{
    public function __construct(
        private BillingAccess $access,
        private BillingSchoolContextPort $school,
        private BillingSettingsRepository $settings,
        private FeeConceptRepository $concepts,
        private ChargeRepository $charges,
        private PaymentRepository $payments,
        private Clock $clock,
    ) {}

    public function __invoke(
        int $actorId,
        ?int $schoolYearId = null,
        string $statusFilter = 'all',
        string $gradeFilter = '',
        string $search = '',
    ): BillingDashboardView {
        $policy = $this->access->policyFor($actorId);
        $policy->assertCanView();

        $years = $this->school->schoolYears();
        $selectedYearId = $schoolYearId ?? $this->school->activeSchoolYearId() ?? ($years[0]['id'] ?? null);
        $currentSettings = $this->settings->current();
        $today = $this->clock->now();

        $settingsView = [
            'exchangeRateFormatted' => $currentSettings->exchangeRate?->format(),
            'exchangeRateDecimal' => $currentSettings->exchangeRate?->decimalInputString(),
            'exchangeRateUpdatedAt' => $currentSettings->exchangeRateUpdatedAt?->format('Y-m-d H:i'),
            'paymentInstructions' => $currentSettings->paymentInstructions,
        ];

        if ($selectedYearId === null) {
            return new BillingDashboardView(
                canManage: $policy->canManage,
                selectedYearId: null,
                schoolYears: $years,
                settings: $settingsView,
                summary: [
                    'billedUsdCents' => 0, 'billedUsdFormatted' => '0,00',
                    'collectedUsdCents' => 0, 'collectedUsdFormatted' => '0,00',
                    'pendingUsdCents' => 0, 'pendingUsdFormatted' => '0,00',
                    'overdueUsdCents' => 0, 'overdueUsdFormatted' => '0,00',
                    'pendingVerificationCount' => 0, 'overdueStudentsCount' => 0,
                ],
                concepts: [],
                students: [],
                pendingPayments: [],
                filters: ['status' => $statusFilter, 'grade' => $gradeFilter, 'search' => $search],
            );
        }

        $enrolled = $this->school->enrolledStudentsInYear($selectedYearId);
        $enrolledById = [];

        foreach ($enrolled as $item) {
            $enrolledById[$item['studentId']] = $item;
        }

        $allCharges = $this->charges->forSchoolYear($selectedYearId);
        $billedTotal = 0;
        $collectedTotal = 0;
        $pendingTotal = 0;
        $overdueTotal = 0;

        /** @var array<int, array{billed: int, paid: int, balance: int, overdue: int, maxDays: int}> $byStudent */
        $byStudent = [];

        foreach ($allCharges as $charge) {
            if ($charge->status === ChargeStatus::Voided) {
                continue;
            }

            $remaining = $charge->remaining()->cents;
            $isOverdue = $charge->isOverdueOn($today);
            $daysOverdue = $isOverdue ? $charge->daysOverdueOn($today) : 0;

            $billedTotal += $charge->netAmount->cents;
            $collectedTotal += $charge->paidAmount->cents;
            $pendingTotal += $remaining;

            if ($isOverdue) {
                $overdueTotal += $remaining;
            }

            $bucket = $byStudent[$charge->studentId] ?? ['billed' => 0, 'paid' => 0, 'balance' => 0, 'overdue' => 0, 'maxDays' => 0];
            $bucket['billed'] += $charge->netAmount->cents;
            $bucket['paid'] += $charge->paidAmount->cents;
            $bucket['balance'] += $remaining;

            if ($isOverdue) {
                $bucket['overdue'] += $remaining;
                $bucket['maxDays'] = max($bucket['maxDays'], $daysOverdue);
            }

            $byStudent[$charge->studentId] = $bucket;
        }

        $overdueStudentsCount = 0;
        $studentRows = [];
        $normalizedSearch = mb_strtolower(trim($search));

        foreach ($enrolled as $student) {
            $bucket = $byStudent[$student['studentId']] ?? ['billed' => 0, 'paid' => 0, 'balance' => 0, 'overdue' => 0, 'maxDays' => 0];

            $accountStatus = match (true) {
                $bucket['overdue'] > 0 => 'moroso',
                $bucket['balance'] > 0 => 'pendiente',
                default => 'al_dia',
            };

            if ($accountStatus === 'moroso') {
                $overdueStudentsCount++;
            }

            if ($statusFilter !== 'all' && $statusFilter !== '' && $accountStatus !== $statusFilter) {
                continue;
            }

            if ($gradeFilter !== '' && $student['gradeCode'] !== $gradeFilter) {
                continue;
            }

            if ($normalizedSearch !== '') {
                $haystack = mb_strtolower($student['fullName'].' '.$student['identification'].' '.$student['sectionLabel']);

                if (! str_contains($haystack, $normalizedSearch)) {
                    continue;
                }
            }

            $studentRows[] = [
                'studentId' => $student['studentId'],
                'fullName' => $student['fullName'],
                'identification' => $student['identification'],
                'gradeCode' => $student['gradeCode'],
                'gradeName' => $student['gradeName'],
                'sectionLabel' => $student['sectionLabel'],
                'status' => $accountStatus,
                'billedUsdCents' => $bucket['billed'],
                'paidUsdCents' => $bucket['paid'],
                'balanceUsdCents' => $bucket['balance'],
                'balanceUsdFormatted' => MoneyUsd::fromCents($bucket['balance'])->format(),
                'overdueUsdCents' => $bucket['overdue'],
                'overdueUsdFormatted' => MoneyUsd::fromCents($bucket['overdue'])->format(),
                'maxDaysOverdue' => $bucket['maxDays'],
            ];
        }

        usort($studentRows, fn (array $a, array $b) => [$b['overdueUsdCents'], $b['balanceUsdCents'], $a['fullName']] <=> [$a['overdueUsdCents'], $a['balanceUsdCents'], $b['fullName']]);

        $conceptsView = array_map(fn ($concept) => [
            'id' => $concept->id ?? 0,
            'name' => $concept->name,
            'type' => $concept->type->value,
            'typeLabel' => $concept->type->label(),
            'amountUsdCents' => $concept->amountUsd->cents,
            'amountUsdFormatted' => $concept->amountUsd->format(),
            'scopeType' => $concept->scopeType,
            'scopeValues' => $concept->scopeValues,
            'dueDay' => $concept->dueDay,
            'active' => $concept->active,
        ], $this->concepts->forSchoolYear($selectedYearId));

        $pending = $this->payments->pendingVerificationForYear($selectedYearId);
        $pendingView = [];

        foreach ($pending as $payment) {
            $studentName = $enrolledById[$payment->studentId]['fullName']
                ?? ($this->school->studentSummary($payment->studentId, $selectedYearId)['fullName'] ?? "Estudiante #{$payment->studentId}");

            $originalFormatted = $payment->currency === Currency::USD
                ? '$ '.MoneyUsd::fromCents($payment->originalAmountCents)->format()
                : 'Bs. '.MoneyVes::fromCents($payment->originalAmountCents)->format();

            $pendingView[] = [
                'id' => $payment->id ?? 0,
                'studentId' => $payment->studentId,
                'studentName' => $studentName,
                'method' => $payment->method->value,
                'methodLabel' => $payment->method->label(),
                'currency' => $payment->currency->value,
                'originalAmountFormatted' => $originalFormatted,
                'exchangeRateFormatted' => $payment->exchangeRate?->format(),
                'usdEquivalentFormatted' => $payment->usdEquivalent->format(),
                'reference' => $payment->reference,
                'paidOn' => $payment->paidOn->format('Y-m-d'),
                'hasEvidence' => $payment->evidencePath !== null,
                'notes' => $payment->notes,
            ];
        }

        return new BillingDashboardView(
            canManage: $policy->canManage,
            selectedYearId: $selectedYearId,
            schoolYears: $years,
            settings: $settingsView,
            summary: [
                'billedUsdCents' => $billedTotal,
                'billedUsdFormatted' => MoneyUsd::fromCents($billedTotal)->format(),
                'collectedUsdCents' => $collectedTotal,
                'collectedUsdFormatted' => MoneyUsd::fromCents($collectedTotal)->format(),
                'pendingUsdCents' => $pendingTotal,
                'pendingUsdFormatted' => MoneyUsd::fromCents($pendingTotal)->format(),
                'overdueUsdCents' => $overdueTotal,
                'overdueUsdFormatted' => MoneyUsd::fromCents($overdueTotal)->format(),
                'pendingVerificationCount' => count($pendingView),
                'overdueStudentsCount' => $overdueStudentsCount,
            ],
            concepts: $conceptsView,
            students: $studentRows,
            pendingPayments: $pendingView,
            filters: ['status' => $statusFilter, 'grade' => $gradeFilter, 'search' => $search],
        );
    }
}

