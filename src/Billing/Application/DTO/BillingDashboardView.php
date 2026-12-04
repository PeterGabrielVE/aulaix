<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\DTO;

final readonly class BillingDashboardView
{
    /**
     * @param  list<array{id: int, name: string, status: string}>  $schoolYears
     * @param  array{exchangeRateFormatted: ?string, exchangeRateDecimal: ?string, exchangeRateUpdatedAt: ?string, paymentInstructions: ?string}  $settings
     * @param  array{billedUsdCents: int, billedUsdFormatted: string, collectedUsdCents: int, collectedUsdFormatted: string, pendingUsdCents: int, pendingUsdFormatted: string, overdueUsdCents: int, overdueUsdFormatted: string, pendingVerificationCount: int, overdueStudentsCount: int}  $summary
     * @param  list<array{id: int, name: string, type: string, typeLabel: string, amountUsdCents: int, amountUsdFormatted: string, scopeType: string, scopeValues: list<string>, dueDay: ?int, active: bool}>  $concepts
     * @param  list<array{studentId: int, fullName: string, identification: string, gradeCode: string, gradeName: string, sectionLabel: string, status: string, billedUsdCents: int, paidUsdCents: int, balanceUsdCents: int, balanceUsdFormatted: string, overdueUsdCents: int, overdueUsdFormatted: string, maxDaysOverdue: int}>  $students
     * @param  list<array{id: int, studentId: int, studentName: string, method: string, methodLabel: string, currency: string, originalAmountFormatted: string, exchangeRateFormatted: ?string, usdEquivalentFormatted: string, reference: ?string, paidOn: string, hasEvidence: bool, notes: ?string}>  $pendingPayments
     * @param  array{status: string, grade: string, search: string}  $filters
     */
    public function __construct(
        public bool $canManage,
        public ?int $selectedYearId,
        public array $schoolYears,
        public array $settings,
        public array $summary,
        public array $concepts,
        public array $students,
        public array $pendingPayments,
        public array $filters,
    ) {}
}

