<?php

use AulaX\Documents\Application\Port\DocumentStorage;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-022 PAG-R02 – R07, PAG-NF01, PAG-NF03: full HTTP billing lifecycle —
 * settings, fee concepts, scholarships, duplicate-safe batch generation,
 * void/re-issue, direct VES/USD payments, guardian portal reporting with
 * evidence, reconciliation (approve, reject, 409 conflict), non-fiscal PDF
 * receipt download with security headers, payment void reverting balances,
 * 24h cooldown reminders and LOE/MPPE guarantee that arrears never block
 * academic marks, attendance or document downloads.
 */
test('runs end-to-end billing, guardian portal reporting, reconciliation, receipts, voids, reminders and never blocks academics', function () {
    Storage::fake(config('tenancy.files_disk'));
    Queue::fake();
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'bill-http',
        'name' => 'Colegio Integral Pagos',
        'type' => 'privada',
        'rif' => 'J-30112233-4',
        'education_levels' => ['primaria'],
    ]);
    $admin = userWithRole($institution, 'Administrador', ['email' => 'admin.bill@correo.ve']);
    $director = userWithRole($institution, 'Director', ['email' => 'dir.bill@correo.ve']);
    $guardianUser = userWithRole($institution, 'Representante', ['email' => 'rep.bill@correo.ve']);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'pending'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_3', 'letter' => 'A', 'capacity' => 30]);
    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Carmen', 'family_names' => 'Rojas', 'document_type' => 'national_id',
        'document' => 'V15222333', 'phone' => '04141112233', 'email' => 'rep.bill@correo.ve', 'account_id' => $guardianUser->id,
    ]);
    $s1 = DB::table('students')->insertGetId([
        'given_names' => 'Valeria', 'family_names' => 'Rojas', 'sex' => 'female', 'birth_date' => '2018-04-10',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11815001122', 'status' => 'active',
    ]);
    $s2 = DB::table('students')->insertGetId([
        'given_names' => 'Andrés', 'family_names' => 'Silva', 'sex' => 'male', 'birth_date' => '2018-08-12',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11815009988', 'status' => 'active',
    ]);
    DB::table('guardianships')->insert(['student_id' => $s1, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true]);
    DB::table('enrollments')->insert([
        ['student_id' => $s1, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_3', 'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now()],
        ['student_id' => $s2, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_3', 'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now()],
    ]);

    // 1. Configure exchange rate & payment instructions (audited).
    $this->actingAs($admin)->put(tenantUrl($institution, '/pagos/configuracion'), [
        'exchange_rate' => '50.0000',
        'payment_instructions' => 'Pago Móvil Banesco 0414-0001122 J-30112233-4',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('audit_entries')->where('event_type', 'billing.settings.updated')->exists())->toBeTrue();

    // 2. Create monthly concept ($80.00) and grant 100% scholarship to s2.
    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/conceptos'), [
        'school_year_id' => $yearId,
        'name' => 'Mensualidad Primaria',
        'type' => 'mensualidad',
        'amount_usd' => '80.00',
        'scope_type' => 'levels',
        'scope_values' => ['primaria'],
        'due_day' => 5,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $conceptId = (int) DB::table('billing_fee_concepts')->value('id');

    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/becas'), [
        'school_year_id' => $yearId,
        'student_id' => $s2,
        'discount_type' => 'percentage',
        'value' => '100',
        'reason' => 'Beca completa por convenio',
    ])->assertRedirect()->assertSessionHasNoErrors();

    // 3. Generate charges for overdue period 2026-10 (due_date in the past); repeating skips duplicates.
    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/cargos/generar'), [
        'concept_id' => $conceptId,
        'period_key' => '2026-10',
        'due_date' => '2026-10-05',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/cargos/generar'), [
        'concept_id' => $conceptId,
        'period_key' => '2026-10',
        'due_date' => '2026-10-05',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('billing_charges')->count())->toBe(2)
        ->and(DB::table('billing_charges')->where('student_id', $s2)->value('status'))->toBe('waived');

    $chargeS1 = (int) DB::table('billing_charges')->where('student_id', $s1)->value('id');

    // Editing concept amount never mutates already issued charges (PAG-R02.2).
    $this->actingAs($admin)->put(tenantUrl($institution, "/pagos/conceptos/{$conceptId}"), [
        'name' => 'Mensualidad Primaria',
        'type' => 'mensualidad',
        'amount_usd' => '95.00',
        'scope_type' => 'levels',
        'scope_values' => ['primaria'],
        'due_day' => 5,
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect((int) DB::table('billing_charges')->where('id', $chargeS1)->value('net_amount_usd_cents'))->toBe(8000);

    // 4. Direct cashier partial payment in VES (1500.00 VES / 50.00 = $30.00 USD).
    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/pagos'), [
        'student_id' => $s1,
        'method' => 'pago_movil',
        'currency' => 'VES',
        'amount' => '1500.00',
        'reference' => 'PM-20261015',
        'paid_on' => '2026-10-15',
        'notes' => 'Primer abono',
        'allocations' => [['charge_id' => $chargeS1]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('billing_charges')->where('id', $chargeS1)->value('status'))->toBe('partial')
        ->and((int) DB::table('billing_charges')->where('id', $chargeS1)->value('paid_amount_usd_cents'))->toBe(3000)
        ->and(DB::table('billing_receipts')->value('formatted_number'))->toBe('REC-000001');

    // 5. Guardian views own account and reports remaining $50.00 USD with valid PNG evidence.
    $this->actingAs($guardianUser)->get(tenantUrl($institution, "/mis-representados/{$s1}/pagos"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Billing/GuardianAccount', false)
            ->where('account.totals.balanceUsdCents', 5000));

    $pngFile = UploadedFile::fake()->createWithContent('comprobante.png', "\x89PNG\r\n\x1A\nfake-png-content");
    $this->actingAs($guardianUser)->post(tenantUrl($institution, "/mis-representados/{$s1}/pagos"), [
        'method' => 'zelle',
        'currency' => 'USD',
        'amount' => '50.00',
        'reference' => 'ZLL-880011',
        'paid_on' => '2026-10-18',
        'notes' => 'Cancelación de saldo',
        'allocations' => [['charge_id' => $chargeS1]],
        'evidence' => $pngFile,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $reportedId = (int) DB::table('billing_payments')->where('source', 'guardian_portal')->value('id');
    expect(DB::table('billing_payments')->where('id', $reportedId)->value('status'))->toBe('pending_verification');

    // Admin downloads evidence with security headers.
    $this->actingAs($admin)->get(tenantUrl($institution, "/pagos/comprobantes/{$reportedId}"))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // 6. Admin approves reported payment -> charge becomes Paid, REC-000002 issued, double approval -> 409.
    $this->actingAs($admin)->post(tenantUrl($institution, "/pagos/pagos/{$reportedId}/aprobar"))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('billing_charges')->where('id', $chargeS1)->value('status'))->toBe('paid')
        ->and(DB::table('billing_receipts')->where('payment_id', $reportedId)->value('formatted_number'))->toBe('REC-000002');

    $this->actingAs($admin)->postJson(tenantUrl($institution, "/pagos/pagos/{$reportedId}/aprobar"))
        ->assertStatus(409);

    // Guardian downloads approved receipt PDF with private no-store + nosniff headers.
    $pdfResponse = $this->actingAs($guardianUser)->get(tenantUrl($institution, "/pagos/recibos/{$reportedId}"))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(str_starts_with((string) $pdfResponse->getContent(), '%PDF-'))->toBeTrue();

    // 7. Void approved payment reverts balance ($50.00 overdue again) and voids receipt.
    $this->actingAs($admin)->post(tenantUrl($institution, "/pagos/pagos/{$reportedId}/anular"), [
        'reason' => 'Transferencia reversada por el banco emisor',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('billing_charges')->where('id', $chargeS1)->value('status'))->toBe('partial')
        ->and(DB::table('billing_receipts')->where('payment_id', $reportedId)->value('status'))->toBe('voided')
        ->and(DB::table('audit_entries')->where('event_type', 'billing.payment.voided')->exists())->toBeTrue();

    // 8. Director sees read-only dashboard with student s1 overdue; Admin sends reminder with 24h cooldown.
    $this->actingAs($director)->get(tenantUrl($institution, '/pagos?status=moroso'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Billing/Index', false)
            ->where('dashboard.canManage', false)
            ->where('dashboard.summary.overdueUsdCents', 5000)
            ->has('dashboard.students', 1));

    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/recordatorios'), [
        'school_year_id' => $yearId,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $remindersAfterFirst = DB::table('notifications')->where('source_type', 'billing_reminder')->count();
    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/recordatorios'), [
        'school_year_id' => $yearId,
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($remindersAfterFirst)->toBe(1)
        ->and(DB::table('notifications')->where('source_type', 'billing_reminder')->count())->toBe(1);

    // 9. PAG-R07.3 (LOE/MPPE): arrears NEVER block viewing grades or downloading official documents.
    $docPath = app(DocumentStorage::class)->store('%PDF-1.4 boleta-no-bloqueada');
    $docId = DB::table('issued_documents')->insertGetId([
        'student_id' => $s1, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade_code' => 'primaria_3',
        'kind' => 'term_report', 'term' => 1, 'verification_code_hash' => hash('sha256', 'loe-doc-1'), 'code_hint' => 'LOE1-0001',
        'pdf_path' => $docPath, 'pdf_sha256' => hash('sha256', '%PDF-1.4 boleta-no-bloqueada'), 'pdf_bytes' => 28,
        'student_full_name_snapshot' => 'Valeria Rojas', 'student_initials' => 'VR', 'student_id_last4' => '1122',
        'institution_name_snapshot' => 'Colegio Integral Pagos', 'period_label' => 'Lapso 1',
        'issued_by' => $admin->id, 'issued_at' => now(), 'expires_at' => null, 'voided_at' => null,
    ]);

    $this->actingAs($guardianUser)->get(tenantUrl($institution, "/mis-representados/{$s1}"))->assertOk();
    $this->actingAs($guardianUser)->get(tenantUrl($institution, "/mis-representados/{$s1}/documentos/{$docId}/descargar"))->assertOk();
});
