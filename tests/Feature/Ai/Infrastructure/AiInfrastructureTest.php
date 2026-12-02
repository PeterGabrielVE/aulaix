<?php

use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\AiUsageEntry;
use AulaX\Ai\Domain\AiUsageStatus;
use AulaX\Catalogs\Application\Subjects;
use AulaX\Shared\Domain\InstitutionId;
use AulaX\Tenancy\Application\Administration\SetInstitutionAiPolicyHandler;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-021 AIA-R01.3, R02.1, R02.3, R02.5, R06.1, R08.2: verifies
 * EloquentAiUsageRepository under RLS, Tenancy AI policy read/write,
 * StudentAiBasicFactsQuery without medical fields, and anonymous section
 * evaluation & attendance risk aggregates against PostgreSQL.
 */
test('persists usage logs under RLS, reads anonymous section metrics without medical data and checks monthly quota', function () {
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'ai-infra',
        'name' => 'Colegio Infra IA',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    useTenant($institution);

    // 1. Default AI policy & platform policy update.
    /** @var AiPolicyPort $policyPort */
    $policyPort = app(AiPolicyPort::class);
    $defaultPolicy = $policyPort->forActiveInstitution('2026-12');
    expect($defaultPolicy->enabled)->toBeTrue()
        ->and($defaultPolicy->monthlyQuota)->toBe(500);

    /** @var SetInstitutionAiPolicyHandler $setPolicy */
    $setPolicy = app(SetInstitutionAiPolicyHandler::class);
    $change = $setPolicy(InstitutionId::fromInt($institution->id), enabled: true, monthlyQuota: 250);
    expect($change['changed'])->toBeTrue()
        ->and($policyPort->forActiveInstitution('2026-12')->monthlyQuota)->toBe(250);

    // 2. Metadata-only usage logs count ONLY completed entries toward quota.
    /** @var AiUsageRepository $usageRepo */
    $usageRepo = app(AiUsageRepository::class);
    $now = new DateTimeImmutable('2026-12-02 12:00:00');
    $usageRepo->record(new AiUsageEntry($director->id, AiFeature::DescriptiveReport, '2026-12', AiUsageStatus::Completed, 'gemini', 'gemini-2.5-flash', 100, 60, 120, $now));
    $usageRepo->record(new AiUsageEntry($director->id, AiFeature::EvaluationPlan, '2026-12', AiUsageStatus::Failed, 'ai-service', null, 0, 0, 50, $now));
    $usageRepo->record(new AiUsageEntry($director->id, AiFeature::SummonsDraft, '2026-12', AiUsageStatus::Blocked, 'none', null, 0, 0, 0, $now));

    $summary = $usageRepo->summaryForMonth('2026-12');
    expect($usageRepo->countCompletedInMonth('2026-12'))->toBe(1)
        ->and($summary)->toBe([
            'completed' => 1,
            'failed' => 1,
            'blocked' => 1,
            'byFeature' => ['descriptive_report' => 1],
        ]);

    // 3. Seed Media General & Primaria sections + student with sensitive medical fields.
    $yearId = DB::table('school_years')->insertGetId(['starts_on' => '2026-09-16', 'ends_on' => '2027-07-15', 'status' => 'active']);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'pending'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);
    $subjectId = app(Subjects::class)->ofLevel('media_general')[0]['id'];
    DB::table('curriculum_subjects')->insert(['school_year_id' => $yearId, 'grade' => 'media_1', 'subject_id' => $subjectId]);
    $mediaSection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'media_1', 'letter' => 'A', 'capacity' => 30]);
    $primarySection = DB::table('sections')->insertGetId(['school_year_id' => $yearId, 'grade' => 'primaria_3', 'letter' => 'A', 'capacity' => 30]);

    $sMedia = DB::table('students')->insertGetId([
        'given_names' => 'Mateo', 'family_names' => 'Silencio', 'sex' => 'male', 'birth_date' => '2013-03-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V35111001',
        'allergies' => 'ALERGIA_CONFIDENCIAL', 'medical_conditions' => 'CONDICION_MEDICA_SECRETA', 'disability' => 'DISCAPACIDAD_SECRETA',
        'status' => 'active',
    ]);
    $sPrimary = DB::table('students')->insertGetId([
        'given_names' => 'Valeria', 'family_names' => 'Sol', 'sex' => 'female', 'birth_date' => '2018-04-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V35111002',
        'allergies' => 'MANI_SECRETO', 'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        ['student_id' => $sMedia, 'school_year_id' => $yearId, 'section_id' => $mediaSection, 'grade' => 'media_1', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
        ['student_id' => $sPrimary, 'school_year_id' => $yearId, 'section_id' => $primarySection, 'grade' => 'primaria_3', 'starts_on' => '2026-09-16', 'registered_by' => $director->id, 'registered_at' => now()],
    ]);

    $planId = DB::table('evaluation_plans')->insertGetId(['school_year_id' => $yearId, 'section_id' => $mediaSection, 'subject_id' => $subjectId, 'term' => 1]);
    $actId = DB::table('evaluation_activities')->insertGetId(['plan_id' => $planId, 'name' => 'Prueba 1', 'date' => '2026-10-12', 'weight' => 10000, 'position' => 1]);
    DB::table('activity_grades')->insert(['activity_id' => $actId, 'student_id' => $sMedia, 'score' => 800, 'not_presented' => false]);
    DB::table('student_marks')->insert(['school_year_id' => $yearId, 'student_id' => $sPrimary, 'period' => '1', 'kind' => 'literal', 'literal' => 'B', 'description' => 'Buen avance.', 'incomplete' => false]);

    $attSessionId = DB::table('attendance_sessions')->insertGetId([
        'school_year_id' => $yearId, 'term' => 1, 'section_id' => $mediaSection, 'subject_id' => $subjectId,
        'occurred_on' => '2026-10-15', 'recorded_by' => $director->id, 'updated_by' => $director->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('attendance_records')->insert([
        'attendance_session_id' => $attSessionId, 'student_id' => $sMedia, 'status' => 'absent',
        'note' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);

    /** @var AiAcademicContextPort $context */
    $context = app(AiAcademicContextPort::class);

    // Pedagogical context NEVER contains medical fields.
    $studentCtx = $context->studentPedagogicalContext($yearId, $primarySection, $sPrimary);
    expect($studentCtx)->not->toBeNull()
        ->and(json_encode($studentCtx))->not->toContain('MANI_SECRETO');

    // Anonymous section metrics contain ZERO student names or IDs.
    $mediaMetrics = $context->anonymousSectionMetrics($yearId, $mediaSection, 1);
    $primaryMetrics = $context->anonymousSectionMetrics($yearId, $primarySection, 1);

    expect($mediaMetrics['studentCount'])->toBe(1)
        ->and($mediaMetrics['evaluatedCount'])->toBe(1)
        ->and($mediaMetrics['failingCount'])->toBe(1)
        ->and($mediaMetrics['attendanceAtRiskCount'])->toBe(1)
        ->and(json_encode($mediaMetrics))->not->toContain('Mateo')->not->toContain('Silencio')->not->toContain('V35111001')->not->toContain('ALERGIA_CONFIDENCIAL')
        ->and($primaryMetrics['literalDistribution'])->toBe(['B' => 1])
        ->and(json_encode($primaryMetrics))->not->toContain('Valeria');
});
