<?php

use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-022 PAG-NF05: billing dashboard (/pagos), administrative student account
 * (/pagos/estudiantes/{student}) and guardian billing portal
 * (/mis-representados/{student}/pagos) pass axe WCAG 2.1 AA accessibility
 * checks at desktop (1280px) and phone (360px) widths without horizontal overflow.
 */
test('renders billing dashboard, student account and guardian billing portal without axe accessibility violations at desktop and 360px', function () {
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'bill-axe',
        'name' => 'Colegio Pagos Accesibles',
        'type' => 'privada',
        'rif' => 'J-30998877-1',
        'education_levels' => ['primaria'],
    ]);
    $admin = userWithRole($institution, 'Administrador', ['email' => 'admin.bill.axe@correo.ve']);
    $guardianUser = userWithRole($institution, 'Representante', ['email' => 'rep.bill.axe@correo.ve']);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Elena',
        'family_names' => 'Torres',
        'document_type' => 'national_id',
        'document' => 'V15887766',
        'phone' => '04148887766',
        'email' => 'rep.bill.axe@correo.ve',
        'account_id' => $guardianUser->id,
    ]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Gabriel',
        'family_names' => 'Torres',
        'sex' => 'male',
        'birth_date' => '2018-04-01',
        'nationality' => 'V',
        'identification_type' => 'school_id',
        'identification' => '11815007788',
        'status' => 'active',
    ]);
    DB::table('guardianships')->insert([
        'student_id' => $studentId,
        'guardian_id' => $guardianId,
        'relationship' => 'mother',
        'is_legal' => true,
        'is_primary' => true,
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade' => 'primaria_3',
        'starts_on' => '2026-09-16',
        'registered_by' => $admin->id,
        'registered_at' => now(),
    ]);

    DB::table('billing_settings')->insert([
        'exchange_rate_scaled' => 485000,
        'exchange_rate_updated_at' => now(),
        'payment_instructions' => 'Pago Móvil Banesco 0414-0001122 J-30998877-1',
        'next_receipt_number' => 1,
        'updated_by' => $admin->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $conceptId = DB::table('billing_fee_concepts')->insertGetId([
        'school_year_id' => $yearId,
        'name' => 'Mensualidad',
        'type' => 'mensualidad',
        'amount_usd_cents' => 8000,
        'scope_type' => 'all',
        'scope_values' => '[]',
        'due_day' => 5,
        'active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $chargeId = DB::table('billing_charges')->insertGetId([
        'school_year_id' => $yearId,
        'student_id' => $studentId,
        'concept_id' => $conceptId,
        'period_key' => '2026-10',
        'description' => 'Mensualidad — 2026-10',
        'due_date' => '2026-10-05',
        'base_amount_usd_cents' => 8000,
        'discount_amount_usd_cents' => 0,
        'net_amount_usd_cents' => 8000,
        'paid_amount_usd_cents' => 0,
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $paymentId = DB::table('billing_payments')->insertGetId([
        'school_year_id' => $yearId,
        'student_id' => $studentId,
        'source' => 'guardian_portal',
        'status' => 'pending_verification',
        'method' => 'pago_movil',
        'currency' => 'VES',
        'original_amount_cents' => 194000,
        'exchange_rate_scaled' => 485000,
        'usd_equivalent_cents' => 4000,
        'reference' => 'PM-AXE-01',
        'paid_on' => '2026-10-10',
        'notes' => 'Abono inicial',
        'submitted_by' => $guardianUser->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('billing_payment_allocations')->insert([
        'payment_id' => $paymentId,
        'charge_id' => $chargeId,
        'amount_usd_cents' => 4000,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. Admin views /pagos (all tabs at 1280px) and /pagos/estudiantes/{student} at 1280px & 360px.
    $this->actingAs($admin);

    foreach ([1280, 360] as $width) {
        $dashboard = visit('/pagos')
            ->withHost("{$institution->subdomain}.localhost")
            ->resize($width, 800)
            ->assertSee('Pagos y cobranza')
            ->assertNoAccessibilityIssues(3)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);

        if ($width === 1280) {
            foreach (['#billing-tab-reconciliation', '#billing-tab-concepts', '#billing-tab-settings'] as $tabSelector) {
                $dashboard->click($tabSelector)
                    ->assertNoAccessibilityIssues(3)
                    ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
            }
        }

        visit("/pagos/estudiantes/{$studentId}")
            ->withHost("{$institution->subdomain}.localhost")
            ->resize($width, 800)
            ->assertSee('Gabriel Torres')
            ->assertNoAccessibilityIssues(3)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    }

    // 2. Guardian views /mis-representados/{student}/pagos at 1280px & 360px.
    $this->actingAs($guardianUser);

    foreach ([1280, 360] as $width) {
        visit("/mis-representados/{$studentId}/pagos")
            ->withHost("{$institution->subdomain}.localhost")
            ->resize($width, 800)
            ->assertSee('Estado de cuenta y pagos')
            ->assertNoAccessibilityIssues(3)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    }
});
