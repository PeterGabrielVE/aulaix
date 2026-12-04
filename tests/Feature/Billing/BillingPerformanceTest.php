<?php

use AulaX\Billing\Application\Dashboard\ShowBillingDashboardQuery;
use AulaX\Billing\Application\Payments\RecordDirectPaymentCommand;
use AulaX\Billing\Application\Payments\RecordDirectPaymentHandler;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-022 PAG-NF04: billing dashboard with 500 enrolled students and 5 000
 * charges + single immutable receipt PDF generation complete under 500 ms.
 */
test('renders billing dashboard for 500 students with 5000 charges and generates a receipt PDF under 500ms', function () {
    Storage::fake(config('tenancy.files_disk'));
    Queue::fake();
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant(['subdomain' => 'bill-perf', 'type' => 'privada', 'education_levels' => ['primaria']]);
    $admin = userWithRole($institution, 'Administrador', ['email' => 'perf-bill@correo.ve']);
    $this->actingAs($admin);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    $sectionIds = [];

    foreach (range('A', 'T') as $letter) {
        $sectionIds[] = DB::table('sections')->insertGetId([
            'school_year_id' => $yearId, 'grade' => 'primaria_4', 'letter' => $letter, 'capacity' => 35,
        ]);
    }
    $conceptId = DB::table('billing_fee_concepts')->insertGetId([
        'school_year_id' => $yearId, 'name' => 'Mensualidad', 'type' => 'mensualidad',
        'amount_usd_cents' => 5000, 'scope_type' => 'all', 'scope_values' => '[]', 'due_day' => 10, 'active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $now = now()->format('Y-m-d H:i:s');
    $studentRows = [];

    for ($i = 1; $i <= 500; $i++) {
        $studentRows[] = [
            'given_names' => "Estudiante{$i}",
            'family_names' => 'Prueba',
            'sex' => 'female',
            'birth_date' => '2017-01-01',
            'nationality' => 'V',
            'identification_type' => 'school_id',
            'identification' => '117'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
            'status' => 'active',
        ];
    }
    DB::table('students')->insert($studentRows);
    $studentIds = DB::table('students')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

    $enrollmentRows = [];

    foreach ($studentIds as $idx => $sid) {
        $enrollmentRows[] = [
            'student_id' => $sid, 'school_year_id' => $yearId, 'section_id' => $sectionIds[intdiv($idx, 25)], 'grade' => 'primaria_4',
            'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => $now,
        ];
    }
    DB::table('enrollments')->insert($enrollmentRows);

    $chargeRows = [];

    foreach ($studentIds as $sid) {
        for ($m = 1; $m <= 10; $m++) {
            $chargeRows[] = [
                'school_year_id' => $yearId,
                'student_id' => $sid,
                'concept_id' => $conceptId,
                'period_key' => sprintf('2026-%02d', $m),
                'description' => "Mensualidad {$m}",
                'due_date' => sprintf('2026-%02d-10', $m),
                'base_amount_usd_cents' => 5000,
                'discount_amount_usd_cents' => 0,
                'net_amount_usd_cents' => 5000,
                'paid_amount_usd_cents' => $m <= 5 ? 5000 : 0,
                'status' => $m <= 5 ? 'paid' : 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
    }

    foreach (array_chunk($chargeRows, 500) as $chunk) {
        DB::table('billing_charges')->insert($chunk);
    }

    // 1. Measure dashboard query with 500 students & 5 000 charges (< 500 ms).
    $t0 = hrtime(true);
    $view = app(ShowBillingDashboardQuery::class)($admin->id, $yearId);
    $dashboardMs = (hrtime(true) - $t0) / 1_000_000;

    expect($view->students)->toHaveCount(500)
        ->and($view->summary['billedUsdCents'])->toBe(25_000_000)
        ->and($dashboardMs)->toBeLessThan(500.0);

    // 2. Measure single direct payment + DomPDF receipt generation (< 500 ms after warm-up).
    $pendingCharges = DB::table('billing_charges')->where('student_id', $studentIds[0])->where('status', 'pending')->pluck('id')->all();
    $handler = app(RecordDirectPaymentHandler::class);

    // Warm up DomPDF font metrics once, then measure the steady-state receipt generation.
    $handler(new RecordDirectPaymentCommand($admin->id, $studentIds[0], 'efectivo_usd', 'USD', '50.00', null, null, '2026-10-10', null, [['chargeId' => (int) $pendingCharges[0]]]));

    $t1 = hrtime(true);
    $handler(new RecordDirectPaymentCommand($admin->id, $studentIds[0], 'efectivo_usd', 'USD', '50.00', null, null, '2026-10-11', null, [['chargeId' => (int) $pendingCharges[1]]]));
    $receiptMs = (hrtime(true) - $t1) / 1_000_000;

    expect($receiptMs)->toBeLessThan(500.0);
})->group('perf');
