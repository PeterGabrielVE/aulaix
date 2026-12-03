<?php

use AulaX\Ai\Application\DTO\AiGenerationResult;
use AulaX\Ai\Application\Port\AiPromptGateway;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use AulaX\Catalogs\Application\Subjects;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-021 AIA-R01 – R08, AIA-NF01, AIA-NF03: security verification covering
 * permissions (Representante/Estudiante 403), Teacher/Coordinator out-of-scope
 * 403, strict PII & medical data exclusion, disabled AI (422), exhausted quota
 * (422), graceful 503 degradation without deducting quota, 10/min rate limit
 * (429) and inactive institution denial (404).
 */
test('enforces permissions, scope, PII pseudonymization, quota, graceful degradation, rate limits and inactive institutions', function () {
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'ai-sec',
        'name' => 'Colegio Seguridad IA',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director', ['email' => 'dir.sec@correo.ve']);
    $coordinator = userWithRole($institution, 'Coordinador', ['email' => 'coord.sec@correo.ve']);
    $teacher = userWithRole($institution, 'Docente', ['email' => 'doc.sec@correo.ve']);
    $guardian = userWithRole($institution, 'Representante', ['email' => 'rep.sec@correo.ve']);
    $studentRole = userWithRole($institution, 'Estudiante', ['email' => 'est.sec@correo.ve']);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'pending'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $subjectId = app(Subjects::class)->ofLevel('media_general')[0]['id'];
    DB::table('curriculum_subjects')->insert(['school_year_id' => $yearId, 'grade' => 'media_1', 'subject_id' => $subjectId]);
    $primarySection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_2', 'letter' => 'A', 'capacity' => 30]);
    $mediaSection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_1', 'letter' => 'A', 'capacity' => 30]);

    // Coordinator only coordinates media_1 (NOT primaria_2). Teacher has NO assignments.
    DB::table('coordinator_assignments')->insert(['school_year_id' => $yearId, 'account_id' => $coordinator->id, 'level' => 'media_general', 'grade' => 'media_1']);

    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Daniela', 'family_names' => 'Confidencial', 'sex' => 'female', 'birth_date' => '2019-02-01',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11919001122',
        'allergies' => 'ALERGIA_SECRETA_NUECES', 'medical_conditions' => 'EPILEPSIA_CONFIDENCIAL', 'disability' => 'DISCAPACIDAD_SECRETA',
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId, 'school_year_id' => $yearId, 'section_id' => $primarySection, 'grade' => 'primaria_2',
        'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now(),
    ]);

    $state = (object) ['unavailable' => false, 'prompts' => []];
    app()->instance(AiPromptGateway::class, new class($state) implements AiPromptGateway
    {
        public function __construct(private object $state) {}

        public function generate(PseudonymizedPrompt $prompt): AiGenerationResult
        {
            $this->state->prompts[] = $prompt;

            if ($this->state->unavailable) {
                throw AiServiceUnavailable::create();
            }

            return new AiGenerationResult('[ESTUDIANTE_1] avanza muy bien.', 'gemini', 'gemini-2.5-flash', 50, 20, 15);
        }
    });

    // 1. Representante & Estudiante get 403 on workspace and every AI POST endpoint (AIA-R07.1, R07.2).
    foreach ([$guardian, $studentRole] as $blockedUser) {
        $this->actingAs($blockedUser)->get(tenantUrl($institution, '/asistente-ia'))->assertForbidden();
        $this->actingAs($blockedUser)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
            'reason_category' => 'academic', 'key_points' => 'Prueba',
        ])->assertForbidden();
    }

    // 2. Teacher & Coordinator out-of-scope requests get 403 (AIA-R07.3).
    $this->actingAs($teacher)->postJson(tenantUrl($institution, '/asistente-ia/informe-descriptivo'), [
        'school_year_id' => $yearId, 'section_id' => $primarySection, 'student_id' => $studentId, 'period' => '1',
    ])->assertForbidden();
    $this->actingAs($teacher)->postJson(tenantUrl($institution, '/asistente-ia/plan-evaluacion'), [
        'school_year_id' => $yearId, 'section_id' => $mediaSection, 'subject_id' => $subjectId, 'term' => 1, 'topics' => 'Álgebra',
    ])->assertForbidden();
    $this->actingAs($teacher)->postJson(tenantUrl($institution, '/asistente-ia/comunicado'), [
        'topic' => 'Circular', 'audience' => 'Familias',
    ])->assertForbidden();
    $this->actingAs($coordinator)->postJson(tenantUrl($institution, '/asistente-ia/informe-descriptivo'), [
        'school_year_id' => $yearId, 'section_id' => $primarySection, 'student_id' => $studentId, 'period' => '1',
    ])->assertForbidden();

    // 3. Medical data & student/free-text PII NEVER reach the outbound AiPromptGateway (AIA-R01.1 – R01.3).
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/informe-descriptivo'), [
        'school_year_id' => $yearId, 'section_id' => $primarySection, 'student_id' => $studentId, 'period' => '1', 'literal' => 'A',
        'strengths' => 'Daniela Confidencial (V-19001122, correo familia@test.ve, tel 0414-8887766) es excelente.',
    ])->assertOk();

    $sentPrompt = $state->prompts[0]->userPrompt;
    expect($sentPrompt)
        ->not->toContain('Daniela')
        ->not->toContain('Confidencial')
        ->not->toContain('11919001122')
        ->not->toContain('19001122')
        ->not->toContain('familia@test.ve')
        ->not->toContain('8887766')
        ->not->toContain('ALERGIA_SECRETA_NUECES')
        ->not->toContain('EPILEPSIA_CONFIDENCIAL')
        ->not->toContain('DISCAPACIDAD_SECRETA');

    // 4. Provider outage returns controlled 503 and does NOT deduct quota (AIA-R02.3, R08.1).
    $completedBeforeFailure = DB::table('ai_usage_logs')->where('status', 'completed')->count();
    $state->unavailable = true;
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
        'reason_category' => 'academic', 'key_points' => 'Revisión',
    ])->assertStatus(503);
    expect(DB::table('ai_usage_logs')->where('status', 'completed')->count())->toBe($completedBeforeFailure)
        ->and(DB::table('ai_usage_logs')->where('status', 'failed')->count())->toBe(1);

    // 5. Exhausted monthly quota returns 422 without contacting the gateway (AIA-R02.2).
    $state->unavailable = false;
    DB::table('institutions')->where('id', $institution->id)->update(['ai_monthly_quota' => $completedBeforeFailure]);
    $promptsBeforeQuota = count($state->prompts);
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
        'reason_category' => 'academic', 'key_points' => 'Revisión',
    ])->assertStatus(422);
    expect(count($state->prompts))->toBe($promptsBeforeQuota);

    // 6. Disabled AI returns 422 without contacting the gateway (AIA-R02.2).
    DB::table('institutions')->where('id', $institution->id)->update(['ai_enabled' => false, 'ai_monthly_quota' => 500]);
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
        'reason_category' => 'academic', 'key_points' => 'Revisión',
    ])->assertStatus(422);
    expect(count($state->prompts))->toBe($promptsBeforeQuota);

    // 7. Rate limiting blocks the 11th generation request within 1 minute with 429 (AIA-NF01).
    // Director already made 4 POST requests to throttle:ai-generate above -> 6 more succeed, 7th hits 429.
    DB::table('institutions')->where('id', $institution->id)->update(['ai_enabled' => true, 'ai_monthly_quota' => 500]);
    for ($i = 0; $i < 6; $i++) {
        $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
            'reason_category' => 'academic', 'key_points' => "Seguimiento #{$i}",
        ])->assertOk();
    }
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
        'reason_category' => 'academic', 'key_points' => 'Solicitud excedida',
    ])->assertTooManyRequests();

    // 8. Inactive institution returns 404 across AI routes (AIA-R08.3).
    DB::table('institutions')->where('id', $institution->id)->update(['status' => 'inactive']);
    $this->actingAs($director)->get(tenantUrl($institution, '/asistente-ia'))->assertNotFound();
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
        'reason_category' => 'academic', 'key_points' => 'Plantel inactivo',
    ])->assertNotFound();
});
