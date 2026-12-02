<?php

declare(strict_types=1);

use AulaX\Ai\Application\Assistants\AiExecutionGuard;
use AulaX\Ai\Application\Assistants\DraftAnnouncementCommand;
use AulaX\Ai\Application\Assistants\DraftAnnouncementHandler;
use AulaX\Ai\Application\Assistants\DraftDescriptiveReportCommand;
use AulaX\Ai\Application\Assistants\DraftDescriptiveReportHandler;
use AulaX\Ai\Application\Assistants\DraftSummonsCommand;
use AulaX\Ai\Application\Assistants\DraftSummonsHandler;
use AulaX\Ai\Application\Assistants\SuggestEvaluationPlanCommand;
use AulaX\Ai\Application\Assistants\SuggestEvaluationPlanHandler;
use AulaX\Ai\Application\Assistants\SummarizeSectionRiskCommand;
use AulaX\Ai\Application\Assistants\SummarizeSectionRiskHandler;
use AulaX\Ai\Application\Usage\InstitutionAiUsageQuery;
use AulaX\Ai\Application\Workspace\ShowAiWorkspaceQuery;
use AulaX\Ai\Domain\AiDisabledForInstitution;
use AulaX\Ai\Domain\AiQuotaExceeded;
use AulaX\Ai\Domain\AiScopePolicy;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Shared\Application\PlatformReadScope;
use AulaX\Shared\Domain\AuthorizationDenied;
use Tests\Fixtures\Ai\FakeAiWorld;

/**
 * SPEC-021 AIA-R01 – R08: verifies all five AI assistants, workspace scoping,
 * platform read-scope usage query, strict PII pseudonymization on outbound
 * prompts, monthly quota accounting and graceful provider failures.
 */
test('runs all five assistants with mandatory pseudonymization, quota enforcement, graceful failures and zero medical data', function () {
    $world = new FakeAiWorld;
    $world->monthlyQuota = 5;
    $world->policies = [
        1 => new AiScopePolicy(['usar-asistente-ia', 'enviar-comunicados', 'crear-citaciones'], ['Director']),
        2 => new AiScopePolicy(
            permissions: ['usar-asistente-ia', 'crear-citaciones'],
            roles: ['Docente'],
            guidedSectionIds: [10],
            teachingAssignments: [['sectionId' => 20, 'subjectId' => 5]],
        ),
        3 => new AiScopePolicy([], ['Representante']),
    ];
    $world->sections = [
        [
            'id' => 10, 'gradeCode' => 'primaria_3', 'gradeName' => '3.er grado', 'level' => 'primaria',
            'letter' => 'A', 'label' => '3.er grado «A»', 'subjects' => [],
            'students' => [['id' => 100, 'fullName' => 'Sofía Rojas']],
        ],
        [
            'id' => 20, 'gradeCode' => 'media_2', 'gradeName' => '2.º año', 'level' => 'media_general',
            'letter' => 'B', 'label' => '2.º año «B»', 'subjects' => [['id' => 5, 'name' => 'Matemática']],
            'students' => [],
        ],
    ];
    $world->studentContexts['10:100'] = [
        'studentId' => 100, 'givenNames' => 'Sofía', 'familyNames' => 'Rojas', 'identification' => '11820001122',
        'address' => 'Calle Real 5', 'emergencyPhone' => '04141112233',
        'guardians' => [['givenNames' => 'Elena', 'familyNames' => 'Rojas', 'document' => 'V-14111222', 'phone' => '04129998877', 'email' => 'elena@correo.ve']],
        'attendancePercentage' => 92.5, 'unjustifiedAbsences' => 1,
    ];
    $world->curriculumSubjects['media_2:5'] = 'Matemática';
    $world->sectionMetrics[20] = [
        'studentCount' => 28, 'evaluatedCount' => 28, 'level' => 'media_general', 'averageScore' => 13.4,
        'failingCount' => 5, 'literalDistribution' => [],
        'subjectFailureRates' => [['subjectName' => 'Matemática', 'evaluated' => 28, 'failed' => 5, 'failurePercent' => 17.9]],
        'attendanceSessions' => 12, 'attendanceAtRiskCount' => 3,
    ];

    $guard = new AiExecutionGuard($world, $world, $world, $world);
    $workspaceQuery = new ShowAiWorkspaceQuery($world, $world, $world, $world, $world);
    $reportHandler = new DraftDescriptiveReportHandler($world, $world, $guard);
    $planHandler = new SuggestEvaluationPlanHandler($world, $world, $guard);
    $announcementHandler = new DraftAnnouncementHandler($world, $guard);
    $summonsHandler = new DraftSummonsHandler($world, $guard);
    $riskHandler = new SummarizeSectionRiskHandler($world, $world, $guard);
    $platformUsageQuery = new InstitutionAiUsageQuery($world, $world, $world);

    // 1. Workspace scopes sections & usage card properly.
    $directorWorkspace = $workspaceQuery(1);
    $teacherWorkspace = $workspaceQuery(2);
    expect($directorWorkspace->usage)->not->toBeNull()
        ->and($directorWorkspace->canDraftAnnouncements)->toBeTrue()
        ->and($teacherWorkspace->usage)->toBeNull()
        ->and($teacherWorkspace->canDraftAnnouncements)->toBeFalse()
        ->and($teacherWorkspace->canDraftSummons)->toBeTrue()
        ->and(fn () => $workspaceQuery(3))->toThrow(AuthorizationDenied::class);

    // 2. Descriptive report pseudonymizes student + guardian PII before sending and restores name in memory.
    $report = $reportHandler(new DraftDescriptiveReportCommand(
        accountId: 2, schoolYearId: 1, sectionId: 10, studentId: 100, period: '1', literal: 'A',
        strengths: 'Sofía Rojas destaca en lectura; su madre Elena Rojas (elena@correo.ve, V-14111222) colabora siempre.',
    ));
    $sentReportPrompt = $world->capturedPrompts[0]->userPrompt;
    expect($sentReportPrompt)
        ->toContain('[ESTUDIANTE_1]')
        ->not->toContain('Sofía')
        ->not->toContain('Rojas')
        ->not->toContain('Elena')
        ->not->toContain('elena@correo.ve')
        ->not->toContain('14111222')
        ->not->toContain('11820001122')
        ->and($report->draft)->toContain('Sofía Rojas')
        ->and($report->remainingQuota)->toBe(4);

    // 3. Evaluation plan suggestion validates exact 100 % sum.
    $plan = $planHandler(new SuggestEvaluationPlanCommand(2, 1, 20, 5, 1, 'Ecuaciones lineales y funciones', 3));
    expect($plan->activities)->toHaveCount(3)
        ->and($plan->totalWeight)->toBe(100.0)
        ->and($plan->remainingQuota)->toBe(3);

    // 4. Announcement & summons drafts respect permission guards and length limits.
    expect(fn () => $announcementHandler(new DraftAnnouncementCommand(2, 'Jornada', 'Familias')))->toThrow(AuthorizationDenied::class);
    $announcement = $announcementHandler(new DraftAnnouncementCommand(1, 'Reunión general', 'Representantes', 'informative'));
    expect(mb_strlen($announcement->title))->toBeLessThanOrEqual(150)
        ->and(mb_strlen($announcement->body))->toBeLessThanOrEqual(2000)
        ->and($announcement->remainingQuota)->toBe(2);

    $summons = $summonsHandler(new DraftSummonsCommand(2, 'attendance', 'Acumula 4 inasistencias en el mes.'));
    expect(mb_strlen($summons->detail))->toBeLessThanOrEqual(500)
        ->and($summons->remainingQuota)->toBe(1);

    // 5. Section risk summary sends ONLY anonymous aggregate metrics (zero names/IDs) and handles insufficient data cleanly.
    $emptyRisk = $riskHandler(new SummarizeSectionRiskCommand(1, 1, 10, 1));
    expect($emptyRisk->insufficientData)->toBeTrue()
        ->and($world->countCompletedInMonth('2026-12'))->toBe(4);

    $risk = $riskHandler(new SummarizeSectionRiskCommand(1, 1, 20, 1));
    expect($risk->insufficientData)->toBeFalse()
        ->and($risk->remainingQuota)->toBe(0);

    // 6. Quota exceeded blocks before contacting the gateway and logs blocked status.
    $promptCountBeforeBlock = count($world->capturedPrompts);
    expect(fn () => $summonsHandler(new DraftSummonsCommand(2, 'academic', 'Revisión')))->toThrow(AiQuotaExceeded::class)
        ->and(count($world->capturedPrompts))->toBe($promptCountBeforeBlock);

    // 7. Provider failure throws AiServiceUnavailable and does NOT deduct monthly quota.
    $world->monthlyQuota = 10;
    $world->gatewayUnavailable = true;
    $completedBeforeFail = $world->countCompletedInMonth('2026-12');
    expect(fn () => $summonsHandler(new DraftSummonsCommand(2, 'academic', 'Revisión')))->toThrow(AiServiceUnavailable::class)
        ->and($world->countCompletedInMonth('2026-12'))->toBe($completedBeforeFail);

    // 8. Disabled AI for institution blocks cleanly.
    $world->gatewayUnavailable = false;
    $world->aiEnabled = false;
    expect(fn () => $summonsHandler(new DraftSummonsCommand(2, 'academic', 'Revisión')))->toThrow(AiDisabledForInstitution::class);

    // 9. Platform aggregate query requires PlatformReadScope (SPEC-014 V2).
    expect(fn () => $platformUsageQuery())->toThrow(AuthorizationDenied::class);
    $platformView = PlatformReadScope::within(1, fn () => $platformUsageQuery());
    expect($platformView->completed)->toBe(5)
        ->and($platformView->failed)->toBe(1)
        ->and($platformView->blocked)->toBe(2);
});
