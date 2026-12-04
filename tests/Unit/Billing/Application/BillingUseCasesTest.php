<?php

use AulaX\Billing\Application\Charges\GenerateChargesCommand;
use AulaX\Billing\Application\Charges\GenerateChargesHandler;
use AulaX\Billing\Application\Charges\VoidChargeCommand;
use AulaX\Billing\Application\Charges\VoidChargeHandler;
use AulaX\Billing\Application\Concepts\CreateFeeConceptCommand;
use AulaX\Billing\Application\Concepts\CreateFeeConceptHandler;
use AulaX\Billing\Application\Dashboard\SendPaymentRemindersCommand;
use AulaX\Billing\Application\Dashboard\SendPaymentRemindersHandler;
use AulaX\Billing\Application\Dashboard\ShowBillingDashboardQuery;
use AulaX\Billing\Application\Dashboard\ShowStudentAccountQuery;
use AulaX\Billing\Application\Discounts\UpsertStudentDiscountCommand;
use AulaX\Billing\Application\Discounts\UpsertStudentDiscountHandler;
use AulaX\Billing\Application\Payments\ApprovePaymentCommand;
use AulaX\Billing\Application\Payments\ApprovePaymentHandler;
use AulaX\Billing\Application\Payments\DownloadReceiptQuery;
use AulaX\Billing\Application\Payments\ReceiptIssuer;
use AulaX\Billing\Application\Payments\RecordDirectPaymentCommand;
use AulaX\Billing\Application\Payments\RecordDirectPaymentHandler;
use AulaX\Billing\Application\Payments\RejectPaymentCommand;
use AulaX\Billing\Application\Payments\RejectPaymentHandler;
use AulaX\Billing\Application\Payments\ReportGuardianPaymentCommand;
use AulaX\Billing\Application\Payments\ReportGuardianPaymentHandler;
use AulaX\Billing\Application\Payments\VoidPaymentCommand;
use AulaX\Billing\Application\Payments\VoidPaymentHandler;
use AulaX\Billing\Application\Portal\ShowGuardianStudentBillingQuery;
use AulaX\Billing\Application\Settings\UpdateBillingSettingsCommand;
use AulaX\Billing\Application\Settings\UpdateBillingSettingsHandler;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\Exception\BillingNotEnabledForInstitution;
use AulaX\Billing\Domain\Exception\ChargeCannotBeVoided;
use AulaX\Billing\Domain\Exception\PaymentAlreadyResolved;
use AulaX\Billing\Domain\PaymentStatus;
use AulaX\Shared\Domain\NotFound;
use Tests\Fixtures\Billing\FakeBillingWorld;

/**
 * SPEC-022 PAG-R01 – R07, PAG-NF01, PAG-NF03: pure in-memory application tests
 * exercising settings, concepts, scholarships, batch charge generation, direct
 * USD/VES payments, guardian portal reporting, reconciliation, receipts, voids
 * and 24h cooldown reminders.
 */
test('executes full billing lifecycle, reconciliation, receipts, voids and reminders in memory', function () {
    $w = new FakeBillingWorld;
    $w->actorPermissions[1] = ['canView' => true, 'canManage' => true]; // Admin
    $w->actorPermissions[2] = ['canView' => true, 'canManage' => false]; // Director
    $w->managers = [['accountId' => 1, 'email' => 'admin@colegio.ve', 'name' => 'Admin']];
    $w->students = [
        ['studentId' => 101, 'fullName' => 'Sofía Pérez', 'identification' => 'V30001', 'level' => 'primaria', 'gradeCode' => 'primaria_3', 'gradeName' => '3.º grado', 'sectionId' => 1, 'sectionLabel' => '3.º grado «A»'],
        ['studentId' => 102, 'fullName' => 'Mateo Díaz', 'identification' => 'V30002', 'level' => 'primaria', 'gradeCode' => 'primaria_3', 'gradeName' => '3.º grado', 'sectionId' => 1, 'sectionLabel' => '3.º grado «A»'],
    ];
    $w->guardianLinks[30] = [101];
    $w->studentGuardians[101] = [['accountId' => 30, 'email' => 'madre101@correo.ve', 'name' => 'Elena']];
    $w->studentGuardians[102] = [['accountId' => 31, 'email' => 'padre102@correo.ve', 'name' => 'Carlos']];

    $settingsRepo = $w->settingsRepo();
    $conceptsRepo = $w->conceptsRepo();
    $discountsRepo = $w->discountsRepo();
    $chargesRepo = $w->chargesRepo();
    $paymentsRepo = $w->paymentsRepo();
    $receiptsRepo = $w->receiptsRepo();
    $issuer = new ReceiptIssuer($settingsRepo, $receiptsRepo, $w, $w, $w);

    // 1. Update exchange rate & payment instructions (audited).
    (new UpdateBillingSettingsHandler($w, $settingsRepo, $w, $w, $w))(new UpdateBillingSettingsCommand(1, '50.0000', 'Pago Móvil 0414-0000000'));
    expect($w->settings->exchangeRate->scaled)->toBe(500000)
        ->and($w->auditEvents)->toHaveCount(1);

    // 2. Create monthly concept ($80.00) and grant 100% scholarship to student 102.
    $conceptId = (new CreateFeeConceptHandler($w, $conceptsRepo))(new CreateFeeConceptCommand(1, 1, 'Mensualidad', 'mensualidad', '80.00', 'levels', ['primaria'], 10));
    (new UpsertStudentDiscountHandler($w, $w, $conceptsRepo, $discountsRepo, $w, $w))(new UpsertStudentDiscountCommand(1, 1, 102, null, 'percentage', '100', 'Beca deportiva'));

    // 3. Generate charges for 2026-10 -> 101 pending ($80), 102 waived ($0); running again skips duplicates.
    $genHandler = new GenerateChargesHandler($w, $conceptsRepo, $w, $discountsRepo, $chargesRepo, $w);
    $first = $genHandler(new GenerateChargesCommand(1, $conceptId, '2026-10', '2026-10-10'));
    $second = $genHandler(new GenerateChargesCommand(1, $conceptId, '2026-10', '2026-10-10'));

    expect($first->created)->toBe(2)->and($first->waived)->toBe(1)
        ->and($second->created)->toBe(0)->and($second->skippedDuplicates)->toBe(2);

    $charge101 = array_values(array_filter($w->charges, fn ($c) => $c->studentId === 101))[0];
    expect($charge101->status)->toBe(ChargeStatus::Pending)
        ->and($charge101->remaining()->cents)->toBe(8000);

    // 4. Direct cashier partial payment in VES (1500.00 VES / 50.00 = $30.00 USD) -> receipt REC-000001.
    $directPaymentId = (new RecordDirectPaymentHandler($w, $settingsRepo, $chargesRepo, $paymentsRepo, $issuer, $w, $w, $w, $w, $w))(new RecordDirectPaymentCommand(
        actorId: 1,
        studentId: 101,
        method: 'pago_movil',
        currency: 'VES',
        amountDecimal: '1500.00',
        exchangeRateDecimal: null,
        reference: 'PM-1001',
        paidOn: '2026-10-15',
        notes: 'Abono inicial',
        allocations: [['chargeId' => $charge101->id]],
    ));

    expect($w->charges[$charge101->id]->status)->toBe(ChargeStatus::Partial)
        ->and($w->charges[$charge101->id]->remaining()->cents)->toBe(5000)
        ->and($receiptsRepo->findByPaymentId($directPaymentId)->formattedNumber)->toBe('REC-000001');

    // Cannot void charge while it has approved payment.
    expect(fn () => (new VoidChargeHandler($w, $chargesRepo, $w, $w, $w))(new VoidChargeCommand(1, $charge101->id, 'Error')))
        ->toThrow(ChargeCannotBeVoided::class);

    // 5. Guardian views own account (101 ok, 102 -> 404) and reports remaining $50.00 USD with PDF evidence.
    $accountQuery = new ShowStudentAccountQuery($w, $w, $settingsRepo, $conceptsRepo, $discountsRepo, $chargesRepo, $paymentsRepo, $receiptsRepo, $w);
    $guardianQuery = new ShowGuardianStudentBillingQuery($w, $w, $accountQuery);
    expect($guardianQuery(30, 101)->totals['balanceUsdCents'])->toBe(5000)
        ->and(fn () => $guardianQuery(30, 102))->toThrow(NotFound::class);

    $reportedId = (new ReportGuardianPaymentHandler($w, $w, $settingsRepo, $chargesRepo, $paymentsRepo, $w, $w, $w))(new ReportGuardianPaymentCommand(
        guardianAccountId: 30,
        studentId: 101,
        method: 'zelle',
        currency: 'USD',
        amountDecimal: '50.00',
        exchangeRateDecimal: null,
        reference: 'ZLL-5500',
        paidOn: '2026-10-18',
        notes: 'Saldo final octubre',
        allocations: [['chargeId' => $charge101->id]],
        evidenceRawBytes: '%PDF-1.4 comprobante',
    ));

    // Reported payment does not deduct balance until approved.
    expect($w->payments[$reportedId]->status)->toBe(PaymentStatus::PendingVerification)
        ->and($w->charges[$charge101->id]->remaining()->cents)->toBe(5000);

    // 6. Approve reported payment -> charge becomes Paid, receipt REC-000002 issued, double approval -> 409.
    $approveHandler = new ApprovePaymentHandler($w, $paymentsRepo, $chargesRepo, $issuer, $w, $w, $w, $w, $w);
    $approveHandler(new ApprovePaymentCommand(1, $reportedId));

    expect($w->charges[$charge101->id]->status)->toBe(ChargeStatus::Paid)
        ->and($receiptsRepo->findByPaymentId($reportedId)->formattedNumber)->toBe('REC-000002')
        ->and(fn () => $approveHandler(new ApprovePaymentCommand(1, $reportedId)))->toThrow(PaymentAlreadyResolved::class)
        ->and(fn () => (new RejectPaymentHandler($w, $paymentsRepo, $w, $w, $w, $w, $w))(new RejectPaymentCommand(1, $reportedId, 'Tarde')))->toThrow(PaymentAlreadyResolved::class);

    // Download receipt authorized for guardian 30 and staff 2, denied (404) for unrelated guardian 31.
    $downloadReceipt = new DownloadReceiptQuery($w, $w, $paymentsRepo, $receiptsRepo, $w);
    expect($downloadReceipt(30, $reportedId)->filename)->toBe('REC-000002.pdf')
        ->and($downloadReceipt(2, $reportedId)->filename)->toBe('REC-000002.pdf')
        ->and(fn () => $downloadReceipt(31, $reportedId))->toThrow(NotFound::class);

    // 7. Void approved payment reverts balance ($50.00 overdue on 2026-10-20) and marks receipt voided.
    (new VoidPaymentHandler($w, $paymentsRepo, $chargesRepo, $receiptsRepo, $w, $w, $w, $w, $w))(new VoidPaymentCommand(1, $reportedId, 'Reverso bancario'));
    expect($w->charges[$charge101->id]->status)->toBe(ChargeStatus::Partial)
        ->and($w->charges[$charge101->id]->remaining()->cents)->toBe(5000)
        ->and($receiptsRepo->findByPaymentId($reportedId)->status)->toBe('voided');

    // 8. Dashboard sees student 101 overdue ($50.00, 10 days) and reminders obey 24h cooldown.
    $dashboard = (new ShowBillingDashboardQuery($w, $w, $settingsRepo, $conceptsRepo, $chargesRepo, $paymentsRepo, $w))(2, 1, 'moroso');
    expect($dashboard->canManage)->toBeFalse()
        ->and($dashboard->summary['overdueUsdCents'])->toBe(5000)
        ->and($dashboard->students)->toHaveCount(1)
        ->and($dashboard->students[0]['maxDaysOverdue'])->toBe(10);

    $remindHandler = new SendPaymentRemindersHandler($w, $chargesRepo, $w, $w, $w);
    $r1 = $remindHandler(new SendPaymentRemindersCommand(1, 1));
    $r2 = $remindHandler(new SendPaymentRemindersCommand(1, 1));
    expect($r1->studentsNotified)->toBe(1)->and($r2->skippedCooldown)->toBe(1);

    // 9. Public institution rejects Billing with 404.
    $w->institutionType = 'publica';
    expect(fn () => (new ShowBillingDashboardQuery($w, $w, $settingsRepo, $conceptsRepo, $chargesRepo, $paymentsRepo, $w))(1, 1))
        ->toThrow(BillingNotEnabledForInstitution::class);
});
