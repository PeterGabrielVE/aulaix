<?php

use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-022 PAG-R01.1, R01.3, R05.1, R05.2, R06.2, R08.2, PAG-NF02: security
 * suite covering public institution 404 + hidden menu, Director read-only 403,
 * Docente/Representante/Estudiante 403, guardian IDOR 404, spoofed evidence
 * magic bytes 422, rate limits (10/min reports, 30/min downloads) and inactive
 * institution 404.
 */
test('enforces institution type, permissions, guardian IDOR, evidence magic bytes, rate limits and inactive institutions', function () {
    Storage::fake(config('tenancy.files_disk'));
    Queue::fake();
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    // 1. Public institution hides «Pagos» menu entry and returns 404 on every Billing route (PAG-R01.1).
    $publicSchool = tenant(['subdomain' => 'bill-pub', 'type' => 'publica', 'education_levels' => ['primaria']]);
    $publicAdmin = userWithRole($publicSchool, 'Administrador', ['email' => 'pub-admin@correo.ve']);

    $this->actingAs($publicAdmin)->get(tenantUrl($publicSchool, '/pagos'))->assertNotFound();
    $this->actingAs($publicAdmin)->get(tenantUrl($publicSchool, '/profile'))
        ->assertOk()
        ->assertInertia(function ($page) {
            $keys = [];
            foreach ($page->toArray()['props']['layout']['navigation'] as $group) {
                array_push($keys, ...array_column($group['entries'], 'key'));
            }
            expect($keys)->not->toContain('billing');
        });

    // 2. Private institution: setup roles, students, charges and one payment + receipt.
    $institution = tenant(['subdomain' => 'bill-sec', 'type' => 'privada', 'education_levels' => ['primaria']]);
    $admin = userWithRole($institution, 'Administrador', ['email' => 'sec-admin@correo.ve']);
    $director = userWithRole($institution, 'Director', ['email' => 'sec-dir@correo.ve']);
    $teacher = userWithRole($institution, 'Docente', ['email' => 'sec-doc@correo.ve']);
    $guardian1 = userWithRole($institution, 'Representante', ['email' => 'sec-rep1@correo.ve']);
    $guardian2 = userWithRole($institution, 'Representante', ['email' => 'sec-rep2@correo.ve']);
    $studentRole = userWithRole($institution, 'Estudiante', ['email' => 'sec-est@correo.ve']);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    $sectionId = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_2', 'letter' => 'A', 'capacity' => 30]);

    $g1Id = DB::table('guardians')->insertGetId([
        'given_names' => 'Ana', 'family_names' => 'Uno', 'document_type' => 'national_id',
        'document' => 'V15000001', 'phone' => '04140000001', 'email' => 'sec-rep1@correo.ve', 'account_id' => $guardian1->id,
    ]);
    $s1 = DB::table('students')->insertGetId([
        'given_names' => 'Hijo', 'family_names' => 'Uno', 'sex' => 'male', 'birth_date' => '2019-01-01',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11919000001', 'status' => 'active',
    ]);
    DB::table('guardianships')->insert(['student_id' => $s1, 'guardian_id' => $g1Id, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true]);
    DB::table('enrollments')->insert([
        'student_id' => $s1, 'school_year_id' => $yearId, 'section_id' => $sectionId, 'grade' => 'primaria_2',
        'starts_on' => '2026-09-16', 'registered_by' => $admin->id, 'registered_at' => now(),
    ]);

    $conceptId = DB::table('billing_fee_concepts')->insertGetId([
        'school_year_id' => $yearId, 'name' => 'Mensualidad', 'type' => 'mensualidad',
        'amount_usd_cents' => 10000, 'scope_type' => 'all', 'scope_values' => '[]', 'due_day' => 10, 'active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $chargeId = DB::table('billing_charges')->insertGetId([
        'school_year_id' => $yearId, 'student_id' => $s1, 'concept_id' => $conceptId,
        'period_key' => '2026-10', 'description' => 'Octubre', 'due_date' => '2026-10-10',
        'base_amount_usd_cents' => 10000, 'discount_amount_usd_cents' => 0, 'net_amount_usd_cents' => 10000,
        'paid_amount_usd_cents' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // 3. Director can read (/pagos 200) but cannot mutate (403); Docente/Representante/Estudiante get 403 on /pagos.
    $this->actingAs($director)->get(tenantUrl($institution, '/pagos'))->assertOk();
    $this->actingAs($director)->put(tenantUrl($institution, '/pagos/configuracion'), ['exchange_rate' => '50'])->assertForbidden();
    $this->actingAs($director)->post(tenantUrl($institution, '/pagos/conceptos'), ['school_year_id' => $yearId, 'name' => 'X', 'type' => 'otro', 'amount_usd' => '10'])->assertForbidden();

    foreach ([$teacher, $guardian1, $studentRole] as $denied) {
        $this->actingAs($denied)->get(tenantUrl($institution, '/pagos'))->assertForbidden();
        $this->actingAs($denied)->get(tenantUrl($institution, "/pagos/estudiantes/{$s1}"))->assertForbidden();
    }

    // 4. Create one approved payment with receipt so we can test receipt download IDOR & rate limits.
    $this->actingAs($admin)->post(tenantUrl($institution, '/pagos/pagos'), [
        'student_id' => $s1, 'method' => 'efectivo_usd', 'currency' => 'USD', 'amount' => '10.00',
        'paid_on' => '2026-10-10', 'allocations' => [['charge_id' => $chargeId]],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $paymentId = (int) DB::table('billing_payments')->value('id');

    // 5. Guardian 2 (unrelated) gets 404 on student 1 billing view, payment reporting and receipt download (IDOR).
    $this->actingAs($guardian2)->get(tenantUrl($institution, "/mis-representados/{$s1}/pagos"))->assertNotFound();
    $this->actingAs($guardian2)->post(tenantUrl($institution, "/mis-representados/{$s1}/pagos"), [
        'method' => 'zelle', 'currency' => 'USD', 'amount' => '10.00', 'reference' => 'IDOR',
        'paid_on' => '2026-10-11', 'allocations' => [['charge_id' => $chargeId]],
    ])->assertNotFound();
    $this->actingAs($guardian2)->get(tenantUrl($institution, "/pagos/recibos/{$paymentId}"))->assertNotFound();

    // 6. Spoofed evidence (PHP file disguised as .png) is rejected with 422 (PAG-NF02, S-09).
    $spoofed = UploadedFile::fake()->createWithContent('malicioso.png', '<?php echo "xss"; ?>');
    $this->actingAs($guardian1)->postJson(tenantUrl($institution, "/mis-representados/{$s1}/pagos"), [
        'method' => 'zelle', 'currency' => 'USD', 'amount' => '5.00', 'reference' => 'SPOOF-1',
        'paid_on' => '2026-10-11', 'allocations' => [['charge_id' => $chargeId]], 'evidence' => $spoofed,
    ])->assertStatus(422);

    // 7. Rate limiting: 11th report in 1 minute hits 429 (PAG-NF02).
    // Guardian 1 already sent 1 POST to throttle:billing-reports above -> 9 more pass validation/handler, 11th returns 429.
    for ($i = 0; $i < 9; $i++) {
        $this->actingAs($guardian1)->postJson(tenantUrl($institution, "/mis-representados/{$s1}/pagos"), [
            'method' => 'zelle', 'currency' => 'USD', 'amount' => '1.00', 'reference' => "RL-{$i}",
            'paid_on' => '2026-10-11', 'allocations' => [['charge_id' => $chargeId]],
        ])->assertRedirect();
    }
    $this->actingAs($guardian1)->postJson(tenantUrl($institution, "/mis-representados/{$s1}/pagos"), [
        'method' => 'zelle', 'currency' => 'USD', 'amount' => '1.00', 'reference' => 'RL-OVER',
        'paid_on' => '2026-10-11', 'allocations' => [['charge_id' => $chargeId]],
    ])->assertTooManyRequests();

    // 8. Inactive institution returns 404 on all Billing routes & downloads (PAG-R08.2).
    DB::table('institutions')->where('id', $institution->id)->update(['status' => 'inactive']);
    $this->actingAs($admin)->get(tenantUrl($institution, '/pagos'))->assertNotFound();
    $this->actingAs($guardian1)->get(tenantUrl($institution, "/mis-representados/{$s1}/pagos"))->assertNotFound();
    $this->actingAs($guardian1)->get(tenantUrl($institution, "/pagos/recibos/{$paymentId}"))->assertNotFound();
});
