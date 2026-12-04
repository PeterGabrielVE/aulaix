<?php

declare(strict_types=1);

namespace Tests\Fixtures\Billing;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditTrail;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\BillingNotifierPort;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Application\Port\ReceiptPdfRenderer;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Application\Port\StudentDiscountRepository;
use AulaX\Billing\Domain\BillingPolicy;
use AulaX\Billing\Domain\BillingSettings;
use AulaX\Billing\Domain\Charge;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\Exception\InvalidReceiptEvidence;
use AulaX\Billing\Domain\FeeConcept;
use AulaX\Billing\Domain\Payment;
use AulaX\Billing\Domain\PaymentReceipt;
use AulaX\Billing\Domain\PaymentStatus;
use AulaX\Billing\Domain\StudentDiscount;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\Clock;
use DateTimeImmutable;

/**
 * Pure in-memory test double providing all Billing Application ports (Q-01).
 */
final class FakeBillingWorld implements AuditTrail, BillingAccess, BillingFileStorage, BillingNotifierPort, BillingSchoolContextPort, Clock, ReceiptPdfRenderer, TransactionManager
{
    public ?string $institutionType = 'privada';

    /** @var array<int, array{canView: bool, canManage: bool}> */
    public array $actorPermissions = [];

    /** @var list<array{accountId: int, email: ?string, name: string}> */
    public array $managers = [];

    public BillingSettings $settings;

    public DateTimeImmutable $now;

    /** @var list<array{id: int, name: string, status: string}> */
    public array $years = [['id' => 1, 'name' => '2026-2027', 'status' => 'active']];

    /** @var list<array{studentId: int, fullName: string, identification: string, level: string, gradeCode: string, gradeName: string, sectionId: int, sectionLabel: string}> */
    public array $students = [];

    /** @var array<int, list<int>> Guardian accountId => studentIds */
    public array $guardianLinks = [];

    /** @var array<int, list<array{accountId: ?int, email: ?string, name: string}>> */
    public array $studentGuardians = [];

    /** @var array<int, FeeConcept> */
    public array $concepts = [];

    /** @var array<int, StudentDiscount> */
    public array $discounts = [];

    /** @var array<int, Charge> */
    public array $charges = [];

    /** @var array<int, Payment> */
    public array $payments = [];

    /** @var array<int, PaymentReceipt> */
    public array $receipts = [];

    /** @var array<string, string> */
    public array $files = [];

    /** @var list<AuditEvent> */
    public array $auditEvents = [];

    /** @var list<array{title: string, body: string, recipients: list<array{accountId: ?int, email: ?string, name: string}>, dedupKey: ?string}> */
    public array $notifications = [];

    /** @var array<string, bool> */
    public array $sentReminderKeys = [];

    public int $nextId = 1;

    public function __construct()
    {
        $this->settings = BillingSettings::defaults();
        $this->now = new DateTimeImmutable('2026-10-20 10:00:00');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function run(callable $operation): mixed
    {
        return $operation();
    }

    public function record(AuditEvent $event): void
    {
        $this->auditEvents[] = $event;
    }

    public function recordForPlatform(AuditEvent $event): void
    {
        $this->auditEvents[] = $event;
    }

    public function policyFor(int $accountId): BillingPolicy
    {
        $perms = $this->actorPermissions[$accountId] ?? ['canView' => false, 'canManage' => false];

        return new BillingPolicy($this->institutionType, $perms['canView'], $perms['canManage']);
    }

    public function billingManagers(): array
    {
        return $this->managers;
    }

    public function storeEvidence(string $rawBytes): array
    {
        if (! str_starts_with($rawBytes, '%PDF-') && ! str_starts_with($rawBytes, "\x89PNG")) {
            throw InvalidReceiptEvidence::create();
        }

        $path = 'evidence/'.($this->nextId++).'.pdf';
        $this->files[$path] = $rawBytes;

        return ['path' => $path, 'mime' => 'application/pdf', 'bytes' => strlen($rawBytes)];
    }

    public function storeReceiptPdf(string $pdfBytes): string
    {
        $path = 'receipts/'.($this->nextId++).'.pdf';
        $this->files[$path] = $pdfBytes;

        return $path;
    }

    public function read(string $path): ?string
    {
        return $this->files[$path] ?? null;
    }

    public function render(array $data): string
    {
        return "%PDF-1.4 {$data['formattedNumber']} {$data['legend']} {$data['usdEquivalentFormatted']}";
    }

    public function institutionBranding(): array
    {
        return ['name' => 'Colegio Prueba', 'rif' => 'J-12345678-9', 'address' => 'Caracas', 'logoDataUri' => null];
    }

    public function schoolYears(): array
    {
        return $this->years;
    }

    public function activeSchoolYearId(): ?int
    {
        return $this->years[0]['id'] ?? null;
    }

    public function enrolledStudentsInYear(int $schoolYearId): array
    {
        return $this->students;
    }

    public function studentSummary(int $studentId, ?int $schoolYearId = null): ?array
    {
        foreach ($this->students as $student) {
            if ($student['studentId'] === $studentId) {
                return $student;
            }
        }

        return null;
    }

    public function isGuardianOfStudent(int $guardianAccountId, int $studentId): bool
    {
        return in_array($studentId, $this->guardianLinks[$guardianAccountId] ?? [], true);
    }

    public function guardiansOfStudent(int $studentId): array
    {
        return $this->studentGuardians[$studentId] ?? [];
    }

    public function notify(string $title, string $body, ?string $actionUrl, array $recipients, ?string $sourceType = null, ?int $sourceId = null, ?string $dedupKey = null): int
    {
        $this->notifications[] = compact('title', 'body', 'recipients', 'dedupKey');

        if ($dedupKey !== null) {
            $this->sentReminderKeys[$dedupKey] = true;
        }

        return count($recipients);
    }

    public function reminderSentToday(int $studentId, string $dateYmd): bool
    {
        return isset($this->sentReminderKeys["billing_reminder:{$studentId}:{$dateYmd}"]);
    }

    public function settingsRepo(): BillingSettingsRepository
    {
        return new class($this) implements BillingSettingsRepository
        {
            public function __construct(private FakeBillingWorld $w) {}

            public function current(): BillingSettings
            {
                return $this->w->settings;
            }

            public function save(BillingSettings $settings): void
            {
                $this->w->settings = $settings;
            }

            public function reserveNextReceiptNumber(): int
            {
                $assigned = $this->w->settings->nextReceiptNumber;
                $this->w->settings = new BillingSettings(
                    $this->w->settings->exchangeRate,
                    $this->w->settings->exchangeRateUpdatedAt,
                    $this->w->settings->paymentInstructions,
                    $assigned + 1,
                    $this->w->settings->updatedBy,
                );

                return $assigned;
            }
        };
    }

    public function conceptsRepo(): FeeConceptRepository
    {
        return new class($this) implements FeeConceptRepository
        {
            public function __construct(private FakeBillingWorld $w) {}

            public function findById(int $conceptId): ?FeeConcept
            {
                return $this->w->concepts[$conceptId] ?? null;
            }

            public function existsByNameInYear(int $schoolYearId, string $name, ?int $ignoreId = null): bool
            {
                foreach ($this->w->concepts as $concept) {
                    if ($concept->schoolYearId === $schoolYearId && mb_strtolower($concept->name) === mb_strtolower($name) && $concept->id !== $ignoreId) {
                        return true;
                    }
                }

                return false;
            }

            public function forSchoolYear(int $schoolYearId): array
            {
                return array_values(array_filter($this->w->concepts, fn (FeeConcept $c) => $c->schoolYearId === $schoolYearId));
            }

            public function save(FeeConcept $concept): int
            {
                $id = $concept->id ?? $this->w->nextId++;
                $this->w->concepts[$id] = new FeeConcept($id, $concept->schoolYearId, $concept->name, $concept->type, $concept->amountUsd, $concept->scopeType, $concept->scopeValues, $concept->dueDay, $concept->active);

                return $id;
            }
        };
    }

    public function discountsRepo(): StudentDiscountRepository
    {
        return new class($this) implements StudentDiscountRepository
        {
            public function __construct(private FakeBillingWorld $w) {}

            public function findById(int $discountId): ?StudentDiscount
            {
                return $this->w->discounts[$discountId] ?? null;
            }

            public function activeForStudentInYear(int $schoolYearId, int $studentId): array
            {
                return array_values(array_filter(
                    $this->w->discounts,
                    fn (StudentDiscount $d) => $d->active && $d->schoolYearId === $schoolYearId && $d->studentId === $studentId,
                ));
            }

            public function activeForStudentsInYear(int $schoolYearId, array $studentIds): array
            {
                $result = [];

                foreach ($studentIds as $studentId) {
                    $result[$studentId] = $this->activeForStudentInYear($schoolYearId, $studentId);
                }

                return $result;
            }

            public function save(StudentDiscount $discount): int
            {
                $id = $discount->id ?? $this->w->nextId++;
                $this->w->discounts[$id] = new StudentDiscount($id, $discount->schoolYearId, $discount->studentId, $discount->conceptId, $discount->discountType, $discount->value, $discount->reason, $discount->active, $discount->createdBy);

                return $id;
            }
        };
    }

    public function chargesRepo(): ChargeRepository
    {
        return new class($this) implements ChargeRepository
        {
            public function __construct(private FakeBillingWorld $w) {}

            public function findById(int $chargeId): ?Charge
            {
                return $this->w->charges[$chargeId] ?? null;
            }

            public function lockByIds(array $chargeIds): array
            {
                $out = [];

                foreach ($chargeIds as $id) {
                    if (isset($this->w->charges[$id])) {
                        $out[$id] = $this->w->charges[$id];
                    }
                }

                return $out;
            }

            public function studentIdsWithActiveCharge(int $conceptId, string $periodKey, array $studentIds): array
            {
                $out = [];

                foreach ($this->w->charges as $charge) {
                    if ($charge->conceptId === $conceptId && $charge->periodKey === $periodKey && $charge->status !== ChargeStatus::Voided && in_array($charge->studentId, $studentIds, true)) {
                        $out[] = $charge->studentId;
                    }
                }

                return array_values(array_unique($out));
            }

            public function forStudentInYear(int $studentId, int $schoolYearId): array
            {
                return array_values(array_filter($this->w->charges, fn (Charge $c) => $c->studentId === $studentId && $c->schoolYearId === $schoolYearId));
            }

            public function forSchoolYear(int $schoolYearId): array
            {
                return array_values(array_filter($this->w->charges, fn (Charge $c) => $c->schoolYearId === $schoolYearId));
            }

            public function saveMany(array $charges): void
            {
                foreach ($charges as $charge) {
                    $this->save($charge);
                }
            }

            public function save(Charge $charge): int
            {
                $id = $charge->id ?? $this->w->nextId++;
                $this->w->charges[$id] = new Charge($id, $charge->schoolYearId, $charge->studentId, $charge->conceptId, $charge->periodKey, $charge->description, $charge->dueDate, $charge->baseAmount, $charge->discountAmount, $charge->netAmount, $charge->paidAmount, $charge->status, $charge->voidedAt, $charge->voidedBy, $charge->voidReason);

                return $id;
            }
        };
    }

    public function paymentsRepo(): PaymentRepository
    {
        return new class($this) implements PaymentRepository
        {
            public function __construct(private FakeBillingWorld $w) {}

            public function findById(int $paymentId): ?Payment
            {
                return $this->w->payments[$paymentId] ?? null;
            }

            public function lockById(int $paymentId): ?Payment
            {
                return $this->w->payments[$paymentId] ?? null;
            }

            public function forStudentInYear(int $studentId, int $schoolYearId): array
            {
                return array_values(array_filter($this->w->payments, fn (Payment $p) => $p->studentId === $studentId && $p->schoolYearId === $schoolYearId));
            }

            public function pendingVerificationForYear(int $schoolYearId): array
            {
                return array_values(array_filter($this->w->payments, fn (Payment $p) => $p->schoolYearId === $schoolYearId && $p->status === PaymentStatus::PendingVerification));
            }

            public function countPendingVerificationForYear(int $schoolYearId): int
            {
                return count($this->pendingVerificationForYear($schoolYearId));
            }

            public function save(Payment $payment): int
            {
                $id = $payment->id ?? $this->w->nextId++;
                $this->w->payments[$id] = new Payment($id, $payment->schoolYearId, $payment->studentId, $payment->source, $payment->status, $payment->method, $payment->currency, $payment->originalAmountCents, $payment->exchangeRate, $payment->usdEquivalent, $payment->reference, $payment->paidOn, $payment->notes, $payment->allocations, $payment->submittedBy, $payment->evidencePath, $payment->evidenceMime, $payment->evidenceBytes, $payment->reviewedBy, $payment->reviewedAt, $payment->rejectionReason, $payment->voidedBy, $payment->voidedAt, $payment->voidReason);

                return $id;
            }
        };
    }

    public function receiptsRepo(): ReceiptRepository
    {
        return new class($this) implements ReceiptRepository
        {
            public function __construct(private FakeBillingWorld $w) {}

            public function findByPaymentId(int $paymentId): ?PaymentReceipt
            {
                foreach ($this->w->receipts as $receipt) {
                    if ($receipt->paymentId === $paymentId) {
                        return $receipt;
                    }
                }

                return null;
            }

            public function byPaymentIds(array $paymentIds): array
            {
                $out = [];

                foreach ($this->w->receipts as $receipt) {
                    if (in_array($receipt->paymentId, $paymentIds, true)) {
                        $out[$receipt->paymentId] = $receipt;
                    }
                }

                return $out;
            }

            public function save(PaymentReceipt $receipt): int
            {
                $id = $receipt->id ?? $this->w->nextId++;
                $this->w->receipts[$id] = new PaymentReceipt($id, $receipt->paymentId, $receipt->receiptNumber, $receipt->formattedNumber, $receipt->status, $receipt->pdfPath, $receipt->pdfSha256, $receipt->pdfBytes, $receipt->issuedBy, $receipt->issuedAt, $receipt->voidedAt, $receipt->voidReason);

                return $id;
            }
        };
    }
}
