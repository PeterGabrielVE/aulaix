<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Dashboard;

use AulaX\Billing\Application\DTO\StudentAccountView;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Application\Port\StudentDiscountRepository;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\Currency;
use AulaX\Billing\Domain\DiscountType;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\MoneyVes;
use AulaX\Shared\Domain\Clock;
use AulaX\Shared\Domain\NotFound;

final readonly class ShowStudentAccountQuery
{
    public function __construct(
        private BillingAccess $access,
        private BillingSchoolContextPort $school,
        private BillingSettingsRepository $settings,
        private FeeConceptRepository $concepts,
        private StudentDiscountRepository $discounts,
        private ChargeRepository $charges,
        private PaymentRepository $payments,
        private ReceiptRepository $receipts,
        private Clock $clock,
    ) {}

    public function __invoke(int $actorId, int $studentId, ?int $schoolYearId = null): StudentAccountView
    {
        $policy = $this->access->policyFor($actorId);
        $policy->assertCanView();

        return $this->buildAccountView($studentId, $schoolYearId, $policy->canManage);
    }

    /**
     * Shared read composition reused by ShowGuardianStudentBillingQuery after
     * enforcing guardian ownership (PAG-R05.1).
     */
    public function buildAccountView(int $studentId, ?int $schoolYearId, bool $canManage): StudentAccountView
    {
        $years = $this->school->schoolYears();
        $selectedYearId = $schoolYearId ?? $this->school->activeSchoolYearId() ?? ($years[0]['id'] ?? null);

        $student = $this->school->studentSummary($studentId, $selectedYearId)
            ?? throw new NotFound('Estudiante no encontrado.');

        $currentSettings = $this->settings->current();
        $settingsView = [
            'exchangeRateFormatted' => $currentSettings->exchangeRate?->format(),
            'exchangeRateDecimal' => $currentSettings->exchangeRate?->decimalInputString(),
            'paymentInstructions' => $currentSettings->paymentInstructions,
        ];

        $today = $this->clock->now();
        $chargesList = $selectedYearId !== null ? $this->charges->forStudentInYear($studentId, $selectedYearId) : [];
        $paymentsList = $selectedYearId !== null ? $this->payments->forStudentInYear($studentId, $selectedYearId) : [];
        $discountsList = $selectedYearId !== null ? $this->discounts->activeForStudentInYear($selectedYearId, $studentId) : [];
        $conceptsList = $selectedYearId !== null ? $this->concepts->forSchoolYear($selectedYearId) : [];

        $paymentIds = array_values(array_filter(array_map(fn ($p) => $p->id, $paymentsList)));
        $receiptsByPayment = $paymentIds !== [] ? $this->receipts->byPaymentIds($paymentIds) : [];

        $billed = 0;
        $paid = 0;
        $balance = 0;
        $overdue = 0;
        $chargesView = [];

        foreach ($chargesList as $charge) {
            $remaining = $charge->remaining()->cents;
            $isOverdue = $charge->isOverdueOn($today);

            if ($charge->status !== ChargeStatus::Voided) {
                $billed += $charge->netAmount->cents;
                $paid += $charge->paidAmount->cents;
                $balance += $remaining;

                if ($isOverdue) {
                    $overdue += $remaining;
                }
            }

            $chargesView[] = [
                'id' => $charge->id ?? 0,
                'conceptId' => $charge->conceptId,
                'periodKey' => $charge->periodKey,
                'description' => $charge->description,
                'dueDate' => $charge->dueDate->format('Y-m-d'),
                'baseUsdFormatted' => $charge->baseAmount->format(),
                'discountUsdFormatted' => $charge->discountAmount->format(),
                'netUsdFormatted' => $charge->netAmount->format(),
                'paidUsdFormatted' => $charge->paidAmount->format(),
                'remainingUsdCents' => $remaining,
                'remainingUsdFormatted' => MoneyUsd::fromCents($remaining)->format(),
                'status' => $charge->status->value,
                'statusLabel' => $charge->status->label(),
                'isOverdue' => $isOverdue,
                'daysOverdue' => $charge->daysOverdueOn($today),
                'voidReason' => $charge->voidReason,
            ];
        }

        $paymentsView = [];

        foreach ($paymentsList as $payment) {
            $receipt = $payment->id !== null ? ($receiptsByPayment[$payment->id] ?? null) : null;
            $originalFormatted = $payment->currency === Currency::USD
                ? '$ '.MoneyUsd::fromCents($payment->originalAmountCents)->format()
                : 'Bs. '.MoneyVes::fromCents($payment->originalAmountCents)->format();

            $paymentsView[] = [
                'id' => $payment->id ?? 0,
                'status' => $payment->status->value,
                'statusLabel' => $payment->status->label(),
                'source' => $payment->source,
                'method' => $payment->method->value,
                'methodLabel' => $payment->method->label(),
                'currency' => $payment->currency->value,
                'originalAmountFormatted' => $originalFormatted,
                'exchangeRateFormatted' => $payment->exchangeRate?->format(),
                'usdEquivalentCents' => $payment->usdEquivalent->cents,
                'usdEquivalentFormatted' => $payment->usdEquivalent->format(),
                'reference' => $payment->reference,
                'paidOn' => $payment->paidOn->format('Y-m-d'),
                'notes' => $payment->notes,
                'hasEvidence' => $payment->evidencePath !== null,
                'receiptNumber' => $receipt?->formattedNumber,
                'receiptStatus' => $receipt?->status,
                'rejectionReason' => $payment->rejectionReason,
                'voidReason' => $payment->voidReason,
            ];
        }

        $discountsView = array_map(fn ($discount) => [
            'id' => $discount->id ?? 0,
            'conceptId' => $discount->conceptId,
            'discountType' => $discount->discountType->value,
            'value' => $discount->value,
            'label' => $discount->discountType === DiscountType::Percentage
                ? "{$discount->value} %"
                : '$ '.MoneyUsd::fromCents($discount->value)->format().' USD',
            'reason' => $discount->reason,
            'active' => $discount->active,
        ], $discountsList);

        $conceptsView = array_map(fn ($concept) => [
            'id' => $concept->id ?? 0,
            'name' => $concept->name,
            'amountUsdFormatted' => $concept->amountUsd->format(),
            'active' => $concept->active,
        ], $conceptsList);

        return new StudentAccountView(
            canManage: $canManage,
            selectedYearId: $selectedYearId,
            schoolYears: $years,
            student: $student,
            settings: $settingsView,
            totals: [
                'billedUsdCents' => $billed,
                'billedUsdFormatted' => MoneyUsd::fromCents($billed)->format(),
                'paidUsdCents' => $paid,
                'paidUsdFormatted' => MoneyUsd::fromCents($paid)->format(),
                'balanceUsdCents' => $balance,
                'balanceUsdFormatted' => MoneyUsd::fromCents($balance)->format(),
                'overdueUsdCents' => $overdue,
                'overdueUsdFormatted' => MoneyUsd::fromCents($overdue)->format(),
            ],
            charges: $chargesView,
            payments: $paymentsView,
            discounts: $discountsView,
            concepts: $conceptsView,
        );
    }
}

