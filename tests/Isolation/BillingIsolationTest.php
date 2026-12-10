<?php

use AulaX\Audit\Application\AuditTrail;
use AulaX\Billing\Application\Charges\GenerateChargesCommand;
use AulaX\Billing\Application\Charges\GenerateChargesHandler;
use AulaX\Billing\Application\Concepts\CreateFeeConceptCommand;
use AulaX\Billing\Application\Concepts\CreateFeeConceptHandler;
use AulaX\Billing\Application\Payments\RecordDirectPaymentCommand;
use AulaX\Billing\Application\Payments\RecordDirectPaymentHandler;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Domain\BillingPolicy;
use AulaX\Tenancy\Application\TenantActivator;
use AulaX\Tenancy\Application\TenantContext;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionMapper;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Audit\RecordingAuditTrail;

/**
 * SPEC-022 PAG-R06.1, PAG-R08.1 (ADR 0011, ADR 0019): all 7 Billing tables,
 * private receipt files and sequential receipt numbers (REC-000001 per
 * institution) are strictly isolated across institutions under committed
 * PostgreSQL RLS — both on direct PostgreSQL and PgBouncer.
 */
test('isolates billing records, files and receipt sequences across institutions under PostgreSQL and PgBouncer', function () {
    Storage::fake(config('tenancy.files_disk'));
    Queue::fake();
    app()->instance(AuditTrail::class, new RecordingAuditTrail);
    app()->instance(BillingAccess::class, new class implements BillingAccess
    {
        public function policyFor(int $accountId): BillingPolicy
        {
            return new BillingPolicy('privada', true, true);
        }

        public function billingManagers(): array
        {
            return [];
        }
    });

    $north = Institution::factory()->create(['subdomain' => 'bill-iso-norte', 'name' => 'Colegio Pagos Norte', 'type' => 'privada', 'education_levels' => ['primaria']]);
    $south = Institution::factory()->create(['subdomain' => 'bill-iso-sur', 'name' => 'Colegio Pagos Sur', 'type' => 'privada', 'education_levels' => ['primaria']]);
    $northCtx = TenantContext::of(InstitutionMapper::toDomain($north));
    $southCtx = TenantContext::of(InstitutionMapper::toDomain($south));

    $actorId = DB::table('users')->insertGetId([
        'name' => 'Admin Multi-Plantel Pagos',
        'email' => 'admin-bill-iso@example.com',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $activator = app(TenantActivator::class);

    $seedAndPay = function (TenantContext $ctx, string $idNumber) use ($activator, $actorId): array {
        return $activator->within($ctx, function () use ($actorId, $idNumber): array {
            $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
            $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_2', 'letter' => 'A', 'capacity' => 30]);
            $studentId = DB::table('students')->insertGetId([
                'given_names' => 'Alumno', 'family_names' => $idNumber, 'sex' => 'male', 'birth_date' => '2019-01-01',
                'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => $idNumber, 'status' => 'active',
            ]);
            DB::table('enrollments')->insert([
                'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_2',
                'starts_on' => '2026-09-16', 'registered_by' => $actorId, 'registered_at' => now(),
            ]);

            $conceptId = app(CreateFeeConceptHandler::class)(new CreateFeeConceptCommand($actorId, $yearId, 'Mensualidad', 'mensualidad', '75.00', 'all', [], 5));
            app(GenerateChargesHandler::class)(new GenerateChargesCommand($actorId, $conceptId, '2026-10', '2026-10-05'));
            $charge = app(ChargeRepository::class)->forStudentInYear($studentId, $yearId)[0];

            $paymentId = app(RecordDirectPaymentHandler::class)(new RecordDirectPaymentCommand(
                $actorId, $studentId, 'efectivo_usd', 'USD', '75.00', null, null, '2026-10-06', null, [['chargeId' => $charge->id]],
            ));
            $receipt = app(ReceiptRepository::class)->findByPaymentId($paymentId);

            return [
                'yearId' => $yearId,
                'studentId' => $studentId,
                'paymentId' => $paymentId,
                'receiptNumber' => $receipt->formattedNumber,
                'pdfPath' => $receipt->pdfPath,
            ];
        });
    };

    $northData = $seedAndPay($northCtx, 'V39000001');
    $southData = $seedAndPay($southCtx, 'V39000002');

    // Each institution starts its own independent sequence at REC-000001.
    expect($northData['receiptNumber'])->toBe('REC-000001')
        ->and($southData['receiptNumber'])->toBe('REC-000001');

    // Outside any tenant transaction, RLS exposes 0 rows in all 7 Billing tables.
    foreach ([
        'billing_settings', 'billing_fee_concepts', 'billing_student_discounts',
        'billing_charges', 'billing_payments', 'billing_payment_allocations', 'billing_receipts',
    ] as $table) {
        expect(DB::table($table)->count())->toBe(0, "{$table} must expose 0 rows outside tenant RLS");
    }

    // Inside North: sees only North's payment/receipt; South's file path is unreadable.
    $activator->within($northCtx, function () use ($northData, $southData): void {
        expect(DB::table('billing_payments')->pluck('id')->all())->toBe([$northData['paymentId']])
            ->and(app(ReceiptRepository::class)->findByPaymentId($southData['paymentId']))->toBeNull()
            ->and(app(BillingFileStorage::class)->read($northData['pdfPath']))->not->toBeNull()
            ->and(app(BillingFileStorage::class)->read($southData['pdfPath']))->toBeNull();
    });

    // Inside South: sees only South's payment/receipt; North's file path is unreadable.
    $activator->within($southCtx, function () use ($northData, $southData): void {
        expect(DB::table('billing_payments')->pluck('id')->all())->toBe([$southData['paymentId']])
            ->and(app(ReceiptRepository::class)->findByPaymentId($northData['paymentId']))->toBeNull()
            ->and(app(BillingFileStorage::class)->read($southData['pdfPath']))->not->toBeNull()
            ->and(app(BillingFileStorage::class)->read($northData['pdfPath']))->toBeNull();
    });
});
