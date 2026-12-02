<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Workspace;

use AulaX\Ai\Application\DTO\AiUsageSummaryView;
use AulaX\Ai\Application\DTO\AiWorkspaceView;
use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\Clock;

/**
 * Loads the AI Assistant workspace for the signed-in staff member, filtered
 * strictly to their academic scope and permissions (AIA-R02.4, R07.1 – R07.4).
 */
final readonly class ShowAiWorkspaceQuery
{
    public function __construct(
        private AiAccess $access,
        private AiPolicyPort $policies,
        private AiUsageRepository $usage,
        private AiAcademicContextPort $context,
        private Clock $clock,
    ) {}

    /**
     * @throws AuthorizationDenied
     */
    public function __invoke(int $accountId): AiWorkspaceView
    {
        $scope = $this->access->policyFor($accountId);
        $scope->assertCanUseAi();

        $periodMonth = $this->clock->now()->format('Y-m');
        $policy = $this->policies->forActiveInstitution($periodMonth);

        $usageView = null;

        if ($scope->canViewInstitutionUsage()) {
            $summary = $this->usage->summaryForMonth($periodMonth);
            $usageView = new AiUsageSummaryView(
                periodMonth: $periodMonth,
                enabled: $policy->enabled,
                monthlyQuota: $policy->monthlyQuota,
                completed: $summary['completed'],
                remaining: $policy->remaining($summary['completed']),
                failed: $summary['failed'],
                blocked: $summary['blocked'],
                byFeature: $summary['byFeature'],
            );
        }

        $activeYear = $this->context->activeSchoolYear();
        $reportSections = [];
        $planSections = [];
        $riskSections = [];

        if ($activeYear !== null) {
            foreach ($this->context->activeYearSections($activeYear['id']) as $section) {
                $canGuideOrManage = $scope->canAccessSectionAsGuideOrManager($section['id'], $section['gradeCode']);

                if ($canGuideOrManage) {
                    $riskSections[] = [
                        'id' => $section['id'],
                        'gradeCode' => $section['gradeCode'],
                        'gradeName' => $section['gradeName'],
                        'level' => $section['level'],
                        'letter' => $section['letter'],
                        'label' => $section['label'],
                    ];

                    if (in_array($section['level'], ['inicial', 'primaria'], true)) {
                        $reportSections[] = [
                            'id' => $section['id'],
                            'gradeCode' => $section['gradeCode'],
                            'gradeName' => $section['gradeName'],
                            'level' => $section['level'],
                            'letter' => $section['letter'],
                            'label' => $section['label'],
                            'students' => $section['students'],
                        ];
                    }
                }

                if ($section['level'] === 'media_general') {
                    $allowedSubjects = array_values(array_filter(
                        $section['subjects'],
                        fn (array $subject) => $scope->canAccessSectionSubject($section['id'], $section['gradeCode'], $subject['id']),
                    ));

                    if ($allowedSubjects !== []) {
                        $planSections[] = [
                            'id' => $section['id'],
                            'gradeCode' => $section['gradeCode'],
                            'gradeName' => $section['gradeName'],
                            'level' => $section['level'],
                            'letter' => $section['letter'],
                            'label' => $section['label'],
                            'subjects' => $allowedSubjects,
                        ];
                    }
                }
            }
        }

        return new AiWorkspaceView(
            enabled: $policy->enabled,
            activeYearId: $activeYear['id'] ?? null,
            activeYearName: $activeYear['name'] ?? null,
            openTerm: $activeYear['openTerm'] ?? null,
            canDraftAnnouncements: $scope->canDraftAnnouncements(),
            canDraftSummons: $scope->canDraftSummons(),
            reportSections: $reportSections,
            planSections: $planSections,
            riskSections: $riskSections,
            usage: $usageView,
        );
    }
}
