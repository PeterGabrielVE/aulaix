<?php

use AulaX\Ai\Application\DTO\AiGenerationResult;
use AulaX\Ai\Application\Port\AiPromptGateway;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use AulaX\Catalogs\Application\Subjects;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-021 AIA-R01 – R07: end-to-end HTTP flows for the AI workspace
 * (/asistente-ia) and all five human-in-the-loop assistants, confirming that
 * real academic/notification records are never mutated automatically.
 */
test('runs end-to-end AI workspace and all five assistants without mutating academic records', function () {
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'ai-http',
        'name' => 'U.E. Asistente Integral',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director', ['email' => 'dir.ai@correo.ve']);
    $teacher = userWithRole($institution, 'Docente', ['email' => 'doc.ai@correo.ve']);
    useTenant($institution);

    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'pending'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $subjectId = app(Subjects::class)->ofLevel('media_general')[0]['id'];
    DB::table('curriculum_subjects')->insert(['school_year_id' => $yearId, 'grade' => 'media_2', 'subject_id' => $subjectId]);
    $primarySection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId, 'grade' => 'primaria_3', 'letter' => 'A', 'capacity' => 30, 'guide_account_id' => $teacher->id,
    ]);
    $mediaSection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_2', 'letter' => 'A', 'capacity' => 30]);

    // Teacher guides Primaria 3 A (guide_account_id) and teaches the Media General subject in 2.º año A.
    DB::table('teaching_assignments')->insert([
        ['section_id' => $mediaSection, 'subject_id' => $subjectId, 'account_id' => $teacher->id],
    ]);

    $sPrimary = DB::table('students')->insertGetId([
        'given_names' => 'Camila', 'family_names' => 'Méndez', 'sex' => 'female', 'birth_date' => '2018-04-10',
        'nationality' => 'V', 'identification_type' => 'school_id', 'identification' => '11815001122', 'status' => 'active',
    ]);
    $sMedia = DB::table('students')->insertGetId([
        'given_names' => 'Gabriel', 'family_names' => 'Torres', 'sex' => 'male', 'birth_date' => '2012-09-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V32100200', 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        ['student_id' => $sPrimary, 'school_year_id' => $yearId, 'section_id' => $primarySection, 'grade' => 'primaria_3', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
        ['student_id' => $sMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade' => 'media_2', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
    ]);

    // Seed one failing Media General grade + one unjustified absence for anonymous risk summary.
    $planId = DB::table('evaluation_plans')->insertGetId(['school_year_id' => $yearId, 'section_id' => $mediaSection, 'subject_id' => $subjectId, 'term' => 1]);
    $actId = DB::table('evaluation_activities')->insertGetId(['plan_id' => $planId, 'name' => 'Examen 1', 'date' => '2026-10-10', 'weight' => 10000, 'position' => 1]);
    DB::table('activity_grades')->insert(['activity_id' => $actId, 'student_id' => $sMedia, 'score' => 800, 'not_presented' => false]);

    $attSession = DB::table('attendance_sessions')->insertGetId([
        'school_year_id' => $yearId, 'term' => 1, 'section_id' => $mediaSection, 'subject_id' => $subjectId,
        'occurred_on' => '2026-10-12', 'recorded_by' => $director->id, 'updated_by' => $director->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('attendance_records')->insert([
        'attendance_session_id' => $attSession, 'student_id' => $sMedia, 'status' => 'absent',
        'note' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Bind deterministic gateway recording every sealed prompt.
    $captured = [];
    app()->instance(AiPromptGateway::class, new class($captured) implements AiPromptGateway
    {
        /** @param list<PseudonymizedPrompt> $captured */
        public function __construct(public array &$captured) {}

        public function generate(PseudonymizedPrompt $prompt): AiGenerationResult
        {
            $this->captured[] = $prompt;

            $text = match ($prompt->feature) {
                AiFeature::DescriptiveReport => '[ESTUDIANTE_1] participa activamente y demuestra responsabilidad en sus actividades diarias.',
                AiFeature::EvaluationPlan => json_encode([
                    'activities' => [
                        ['name' => 'Taller guiado', 'description' => 'Práctica colaborativa.', 'weight' => 30],
                        ['name' => 'Exposición oral', 'description' => 'Dominio conceptual.', 'weight' => 30],
                        ['name' => 'Prueba escrita', 'description' => 'Evaluación integral.', 'weight' => 40],
                    ],
                ], JSON_THROW_ON_ERROR),
                AiFeature::AnnouncementDraft => json_encode([
                    'title' => 'Jornada pedagógica del plantel',
                    'body' => 'Estimados representantes, les invitamos a la jornada informativa del primer lapso.',
                ], JSON_THROW_ON_ERROR),
                AiFeature::SummonsDraft => 'Solicitamos su asistencia al plantel para conversar sobre el seguimiento de asistencia y acordar estrategias de apoyo.',
                AiFeature::SectionRiskSummary => 'La sección presenta un 100 % de riesgo en la materia evaluada y requiere refuerzo pedagógico inmediato.',
            };

            return new AiGenerationResult($text, 'gemini', 'gemini-2.5-flash', 110, 70, 35);
        }
    });

    // 1. Director opens /asistente-ia and sees monthly usage card + all sections.
    $this->actingAs($director)->get(tenantUrl($institution, '/asistente-ia'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Ai/Index', false)
            ->where('workspace.enabled', true)
            ->where('workspace.usage.monthlyQuota', 500)
            ->where('workspace.usage.completed', 0)
            ->where('workspace.canDraftAnnouncements', true)
            ->has('workspace.reportSections', 1)
            ->has('workspace.planSections', 1)
            ->has('workspace.riskSections', 2));

    // 2. Teacher opens /asistente-ia -> no institution usage card, only own guided/taught scope.
    $this->actingAs($teacher)->get(tenantUrl($institution, '/asistente-ia'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Ai/Index', false)
            ->where('workspace.usage', null)
            ->where('workspace.canDraftAnnouncements', false)
            ->where('workspace.canDraftSummons', true));

    // 3. Descriptive report draft (restores student name in memory, never writes student_marks).
    $this->actingAs($teacher)->postJson(tenantUrl($institution, '/asistente-ia/informe-descriptivo'), [
        'school_year_id' => $yearId,
        'section_id' => $primarySection,
        'student_id' => $sPrimary,
        'period' => '1',
        'literal' => 'A',
        'strengths' => 'Camila Méndez lee con fluidez.',
    ])->assertOk()
        ->assertJsonPath('remainingQuota', 499)
        ->assertJsonFragment(['draft' => 'Camila Méndez participa activamente y demuestra responsabilidad en sus actividades diarias.']);

    expect(DB::table('student_marks')->count())->toBe(0);

    // 4. Media General evaluation plan suggestion (exact 100 % sum, never writes new plans).
    $plansBefore = DB::table('evaluation_plans')->count();
    $this->actingAs($teacher)->postJson(tenantUrl($institution, '/asistente-ia/plan-evaluacion'), [
        'school_year_id' => $yearId,
        'section_id' => $mediaSection,
        'subject_id' => $subjectId,
        'term' => 1,
        'topics' => 'Ecuaciones de primer grado y sistemas lineales',
        'activity_count' => 3,
    ])->assertOk()
        ->assertJsonPath('totalWeight', 100)
        ->assertJsonCount(3, 'activities');

    expect(DB::table('evaluation_plans')->count())->toBe($plansBefore);

    // 5. Announcement draft (Director) & summons draft (Teacher) without creating real rows.
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/comunicado'), [
        'topic' => 'Jornada informativa de inicio de lapso',
        'audience' => 'Todos los representantes',
        'tone' => 'informative',
    ])->assertOk()
        ->assertJsonPath('title', 'Jornada pedagógica del plantel');

    $this->actingAs($teacher)->postJson(tenantUrl($institution, '/asistente-ia/citacion'), [
        'reason_category' => 'attendance',
        'key_points' => 'Tres inasistencias injustificadas en octubre.',
    ])->assertOk()
        ->assertJsonPath('remainingQuota', 496);

    expect(DB::table('announcements')->count())->toBe(0)
        ->and(DB::table('summons')->count())->toBe(0);

    // 6. Anonymous section risk summary (Director).
    $this->actingAs($director)->postJson(tenantUrl($institution, '/asistente-ia/resumen-seccion'), [
        'school_year_id' => $yearId,
        'section_id' => $mediaSection,
        'term' => 1,
    ])->assertOk()
        ->assertJsonPath('insufficientData', false)
        ->assertJsonPath('metrics.failingCount', 1)
        ->assertJsonPath('metrics.attendanceAtRiskCount', 1)
        ->assertJsonPath('remainingQuota', 495);

    // Verify metadata-only usage logs counted all 5 completed executions with zero PII.
    expect(DB::table('ai_usage_logs')->where('status', 'completed')->count())->toBe(5)
        ->and($captured)->toHaveCount(5)
        ->and($captured[0]->userPrompt)->not->toContain('Camila')->not->toContain('Méndez')->not->toContain('11815001122')
        ->and($captured[4]->userPrompt)->not->toContain('Gabriel')->not->toContain('Torres')->not->toContain('V32100200');
});
