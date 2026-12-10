<?php

use AulaX\Audit\Application\AuditTrail;
use AulaX\Billing\Application\Payments\RecordDirectPaymentCommand;
use AulaX\Billing\Application\Payments\RecordDirectPaymentHandler;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Domain\BillingPolicy;
use AulaX\Billing\Domain\Exception\OverpaymentRejected;
use AulaX\Tenancy\Application\TenantActivator;
use AulaX\Tenancy\Application\TenantContext;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionMapper;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Audit\RecordingAuditTrail;

/**
 * SPEC-022 PAG-R04.3, PAG-R05.5, PAG-R06.1 (ADR 0019): proves on two real
 * PostgreSQL connections that FOR UPDATE locks on billing_charges and
 * billing_settings block rival writers until commit, preventing concurrent
 * overpayments and guaranteeing unique sequential receipt numbers.
 */
function rivalBillingPdo(): PDO
{
    $config = config('database.connections.pgsql');
    $host = $config['host'] === 'pgbouncer' ? 'postgres' : $config['host'];
    $port = $config['host'] === 'pgbouncer' ? 5432 : $config['port'];

    $pdo = new PDO("pgsql:host={$host};port={$port};dbname={$config['database']}", $config['username'], $config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    return $pdo;
}

test('prevents concurrent overpayments and assigns unique sequential receipt numbers under row locking', function () {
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

    $institution = Institution::factory()->create(['subdomain' => 'bill-conc', 'name' => 'Colegio Concurrencia', 'type' => 'privada', 'education_levels' => ['primaria']]);
    $ctx = TenantContext::of(InstitutionMapper::toDomain($institution));
    $actorId = DB::table('users')->insertGetId([
        'name' => 'Cajero Concurrente',
        'email' => 'cajero-conc@example.com',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $activator = app(TenantActivator::class);

    [$studentId, $charge1, $charge2] = $activator->within($ctx, function () use ($actorId): array {
        $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
        $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_2', 'letter' => 'A', 'capacity' => 30]);
        $studentId = DB::table('students')->insertGetId([
            'given_names' => 'Diego', 'family_names' => 'Lock', 'sex' => 'male', 'birth_date' => '2019-05-01',
            'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V39001122', 'status' => 'active',
        ]);
        DB::table('enrollments')->insert([
            'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_2',
            'starts_on' => '2026-09-16', 'registered_by' => $actorId, 'registered_at' => now(),
        ]);
        DB::table('billing_settings')->insert(['next_receipt_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $conceptId = DB::table('billing_fee_concepts')->insertGetId([
            'school_year_id' => $yearId, 'name' => 'Mensualidad', 'type' => 'mensualidad',
            'amount_usd_cents' => 5000, 'scope_type' => 'all', 'scope_values' => '[]', 'due_day' => 10, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $c1 = DB::table('billing_charges')->insertGetId([
            'school_year_id' => $yearId, 'student_id' => $studentId, 'concept_id' => $conceptId,
            'period_key' => '2026-10', 'description' => 'Octubre', 'due_date' => '2026-10-10',
            'base_amount_usd_cents' => 5000, 'discount_amount_usd_cents' => 0, 'net_amount_usd_cents' => 5000,
            'paid_amount_usd_cents' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $c2 = DB::table('billing_charges')->insertGetId([
            'school_year_id' => $yearId, 'student_id' => $studentId, 'concept_id' => $conceptId,
            'period_key' => '2026-11', 'description' => 'Noviembre', 'due_date' => '2026-11-10',
            'base_amount_usd_cents' => 5000, 'discount_amount_usd_cents' => 0, 'net_amount_usd_cents' => 5000,
            'paid_amount_usd_cents' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$studentId, $c1, $c2];
    });

    $rival = rivalBillingPdo();
    $chargeLockedByUs = false;
    $settingsLockedByUs = false;
    $payment1Id = null;

    // 1. Inside transaction A, pay charge1 ($50) and verify rival connection gets 55P03 (lock_not_available) on BOTH charge1 and billing_settings.
    $activator->within($ctx, function () use ($actorId, $studentId, $charge1, $institution, $rival, &$chargeLockedByUs, &$settingsLockedByUs, &$payment1Id): void {
        $payment1Id = app(RecordDirectPaymentHandler::class)(new RecordDirectPaymentCommand(
            $actorId, $studentId, 'efectivo_usd', 'USD', '50.00', null, null, '2026-10-10', null, [['chargeId' => $charge1]],
        ));

        $rival->beginTransaction();
        $rival->query("select set_config('app.current_institution_id', '{$institution->id}', true)");

        try {
            $rival->query("select id from billing_charges where id = {$charge1} for update nowait");
        } catch (PDOException $e) {
            $chargeLockedByUs = $e->getCode() === '55P03';
        }
        $rival->rollBack();

        $rival->beginTransaction();
        $rival->query("select set_config('app.current_institution_id', '{$institution->id}', true)");

        try {
            $rival->query('select id from billing_settings for update nowait');
        } catch (PDOException $e) {
            $settingsLockedByUs = $e->getCode() === '55P03';
        }
        $rival->rollBack();
    });

    expect($chargeLockedByUs)->toBeTrue()
        ->and($settingsLockedByUs)->toBeTrue();

    // 2. After commit of transaction A, rival paying the same charge1 is rejected (OverpaymentRejected), while paying charge2 receives REC-000002.
    expect(fn () => $activator->within($ctx, fn () => app(RecordDirectPaymentHandler::class)(new RecordDirectPaymentCommand(
        $actorId, $studentId, 'efectivo_usd', 'USD', '50.00', null, null, '2026-10-10', null, [['chargeId' => $charge1]],
    ))))->toThrow(OverpaymentRejected::class);

    $payment2Id = $activator->within($ctx, fn () => app(RecordDirectPaymentHandler::class)(new RecordDirectPaymentCommand(
        $actorId, $studentId, 'efectivo_usd', 'USD', '50.00', null, null, '2026-11-10', null, [['chargeId' => $charge2]],
    )));

    $activator->within($ctx, function () use ($payment1Id, $payment2Id): void {
        $r1 = app(ReceiptRepository::class)->findByPaymentId($payment1Id);
        $r2 = app(ReceiptRepository::class)->findByPaymentId($payment2Id);
        $settings = app(BillingSettingsRepository::class)->current();

        expect($r1->formattedNumber)->toBe('REC-000001')
            ->and($r2->formattedNumber)->toBe('REC-000002')
            ->and($settings->nextReceiptNumber)->toBe(3);
    });
});
