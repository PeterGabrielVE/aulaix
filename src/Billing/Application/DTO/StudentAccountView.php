<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\DTO;

final readonly class StudentAccountView
{
    /**
     * @param  array{studentId: int, fullName: string, identification: string, level: ?string, gradeCode: ?string, gradeName: ?string, sectionLabel: ?string}  $student
     * @param  list<array{id: int, name: string, status: string}>  $schoolYears
     * @param  array{exchangeRateFormatted: ?string, exchangeRateDecimal: ?string, paymentInstructions: ?string}  $settings
     * @param  array{billedUsdCents: int, billedUsdFormatted: string, paidUsdCents: int, paidUsdFormatted: string, balanceUsdCents: int, balanceUsdFormatted: string, overdueUsdCents: int, overdueUsdFormatted: string}  $totals
     * @param  list<array{id: int, conceptId: int, periodKey: string, description: string, dueDate: string, baseUsdFormatted: string, discountUsdFormatted: string, netUsdFormatted: string, paidUsdFormatted: string, remainingUsdCents: int, remainingUsdFormatted: string, status: string, statusLabel: string, isOverdue: bool, daysOverdue: int, voidReason: ?string}>  $charges
     * @param  list<array{id: int, status: string, statusLabel: string, source: string, method: string, methodLabel: string, currency: string, originalAmountFormatted: string, exchangeRateFormatted: ?string, usdEquivalentCents: int, usdEquivalentFormatted: string, reference: ?string, paidOn: string, notes: ?string, hasEvidence: bool, receiptNumber: ?string, receiptStatus: ?string, rejectionReason: ?string, voidReason: ?string}>  $payments
     * @param  list<array{id: int, conceptId: ?int, discountType: string, value: int, label: string, reason: string, active: bool}>  $discounts
     * @param  list<array{id: int, name: string, amountUsdFormatted: string, active: bool}>  $concepts
     */
    public function __construct(
        public bool $canManage,
        public ?int $selectedYearId,
        public array $schoolYears,
        public array $student,
        public array $settings,
        public array $totals,
        public array $charges,
        public array $payments,
        public array $discounts,
        public array $concepts,
    ) {}
}

