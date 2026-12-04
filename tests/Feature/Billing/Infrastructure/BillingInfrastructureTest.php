<?php

use AulaX\Billing\Application\Charges\GenerateChargesCommand;
use AulaX\Billing\Application\Charges\GenerateChargesHandler;
use AulaX\Billing\Application\Charges\VoidChargeCommand;
use AulaX\Billing\Application\Charges\VoidChargeHandler;
use AulaX\Billing\Application\Concepts\CreateFeeConceptCommand;
use AulaX\Billing\Application\Concepts\CreateFeeConceptHandler;
use AulaX\Billing\Application\Payments\RecordDirectPaymentCommand;
use AulaX\Billing\Application\Payments\RecordDirectPaymentHandler;
use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Application\Settings\UpdateBillingSettingsCommand;
use AulaX\Billing\Application\Settings\UpdateBillingSettingsHandler;
use AulaX\Billing\Domain\Exception\InvalidReceiptEvidence;
use AulaX\Billing\Domain\PaymentReceipt;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-022 PAG-R02.3, R03.1, R04.3, R05.2, R06.1, R08.1, PAG-NF02: real
 * PostgreSQL persistence under RLS, partial unique charge re-issuance after
 * voiding, evidence magic bytes validation and real DomPDF receipt rendering.
 */
test('persists billing aggregates under RLS, validates evidence magic bytes and renders immutable non-fiscal receipt PDFs', function () {
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'bill-infra',
        'name' => 'Colegio Pagos Infra',
        'type' => 'privada',
        'rif' => 'J-40123456-7',
        'education_levels' => ['primaria'],
    ]);
    $admin = userWithRole($institution, 'Administrador', ['email' => 'admin.infra@correo.ve']);
    $this->actingAs($admin);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_2', 'letter' => 'A', 'capacity' => 30]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Lucía', 'family_names' => 'Vargas', 'sex' => 'female', 'birth_date' => '2019-03-15',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11919002233', 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_2',
        'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now(),
    ]);

    // 1. Settings & concept & batch charge generation.
    app(UpdateBillingSettingsHandler::class)(new UpdateBillingSettingsCommand($admin->id, '48.5000', 'Pago Móvil 0414-1234567'));
    $conceptId = app(CreateFeeConceptHandler::class)(new CreateFeeConceptCommand($admin->id, $yearId, 'Mensualidad', 'mensualidad', '60.00', 'all', [], 10));

    $gen = app(GenerateChargesHandler::class)(new GenerateChargesCommand($admin->id, $conceptId, '2026-10', '2026-10-10'));
    expect($gen->created)->toBe(1);

    // Voiding allows re-issuing the exact same concept + period (partial unique index WHERE status <> 'voided').
    $firstChargeId = (int) DB::table('billing_charges')->value('id');
    app(VoidChargeHandler::class)(new VoidChargeCommand($admin->id, $firstChargeId, 'Reemisión con ajuste'));
    $regen = app(GenerateChargesHandler::class)(new GenerateChargesCommand($admin->id, $conceptId, '2026-10', '2026-10-10'));
    expect($regen->created)->toBe(1);

    $activeChargeId = (int) DB::table('billing_charges')->where('status', 'pending')->value('id');

    // 2. Direct payment generates real immutable DomPDF receipt stored privately with SHA-256.
    $paymentId = app(RecordDirectPaymentHandler::class)(new RecordDirectPaymentCommand(
        actorId: $admin->id,
        studentId: $studentId,
        method: 'pago_movil',
        currency: 'VES',
        amountDecimal: '2910.00',
        exchangeRateDecimal: null,
        reference: 'PM-882211',
        paidOn: '2026-10-08',
        notes: 'Pago completo octubre',
        allocations: [['chargeId' => $activeChargeId]],
    ));

    $receipt = app(ReceiptRepository::class)->findByPaymentId($paymentId);
    $storage = app(BillingFileStorage::class);
    $pdfBytes = $storage->read($receipt->pdfPath);

    expect($receipt->formattedNumber)->toBe('REC-000001')
        ->and($receipt->status)->toBe(PaymentReceipt::STATUS_VALID)
        ->and($pdfBytes)->not->toBeNull()
        ->and(str_starts_with($pdfBytes, '%PDF-'))->toBeTrue()
        ->and(hash('sha256', $pdfBytes))->toBe($receipt->pdfSha256);

    // 3. Evidence magic-byte validation accepts PNG/PDF and rejects spoofed plain-text / PHP files.
    $storedPng = $storage->storeEvidence("\x89PNG\r\n\x1A\nfake-png-body");
    expect($storedPng['mime'])->toBe('image/png')
        ->and($storage->read($storedPng['path']))->toBe("\x89PNG\r\n\x1A\nfake-png-body");

    expect(fn () => $storage->storeEvidence('<?php system($_GET["c"]); ?>'))
        ->toThrow(InvalidReceiptEvidence::class);
});

