<?php

namespace App\Http\Controllers;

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
use AulaX\Ai\Application\Workspace\ShowAiWorkspaceQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * «Asistente IA» (SPEC-021 AIA-R01 – R08, ADR 0018): human-in-the-loop
 * drafting and anonymous section risk analytics. Never writes to Evaluation
 * or Notifications; every prompt is pseudonymized inside Ai\Application.
 */
class AiAssistantController extends Controller
{
    public function index(Request $request, ShowAiWorkspaceQuery $query): InertiaResponse
    {
        $view = $query((int) $request->user()->id);

        return Inertia::render('Ai/Index', [
            'workspace' => [
                'enabled' => $view->enabled,
                'activeYearId' => $view->activeYearId,
                'activeYearName' => $view->activeYearName,
                'openTerm' => $view->openTerm,
                'canDraftAnnouncements' => $view->canDraftAnnouncements,
                'canDraftSummons' => $view->canDraftSummons,
                'reportSections' => $view->reportSections,
                'planSections' => $view->planSections,
                'riskSections' => $view->riskSections,
                'usage' => $view->usage === null ? null : [
                    'periodMonth' => $view->usage->periodMonth,
                    'enabled' => $view->usage->enabled,
                    'monthlyQuota' => $view->usage->monthlyQuota,
                    'completed' => $view->usage->completed,
                    'remaining' => $view->usage->remaining,
                    'failed' => $view->usage->failed,
                    'blocked' => $view->usage->blocked,
                    'byFeature' => $view->usage->byFeature,
                ],
            ],
        ]);
    }

    public function descriptiveReport(Request $request, DraftDescriptiveReportHandler $handler): JsonResponse
    {
        $data = $request->validate([
            'school_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'student_id' => ['required', 'integer', 'min:1'],
            'period' => ['required', Rule::in(['1', '2', '3', 'final'])],
            'literal' => ['nullable', Rule::in(['A', 'B', 'C', 'D', 'E'])],
            'strengths' => ['nullable', 'string', 'max:800'],
            'areas_to_improve' => ['nullable', 'string', 'max:800'],
        ]);

        $view = $handler(new DraftDescriptiveReportCommand(
            accountId: (int) $request->user()->id,
            schoolYearId: (int) $data['school_year_id'],
            sectionId: (int) $data['section_id'],
            studentId: (int) $data['student_id'],
            period: (string) $data['period'],
            literal: isset($data['literal']) ? (string) $data['literal'] : null,
            strengths: (string) ($data['strengths'] ?? ''),
            areasToImprove: (string) ($data['areas_to_improve'] ?? ''),
        ));

        return response()->json([
            'draft' => $view->draft,
            'notice' => $view->notice,
            'remainingQuota' => $view->remainingQuota,
        ]);
    }

    public function evaluationPlan(Request $request, SuggestEvaluationPlanHandler $handler): JsonResponse
    {
        $data = $request->validate([
            'school_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'term' => ['required', 'integer', 'min:1', 'max:3'],
            'topics' => ['required', 'string', 'max:1000'],
            'activity_count' => ['nullable', 'integer', 'min:2', 'max:8'],
        ]);

        $view = $handler(new SuggestEvaluationPlanCommand(
            accountId: (int) $request->user()->id,
            schoolYearId: (int) $data['school_year_id'],
            sectionId: (int) $data['section_id'],
            subjectId: (int) $data['subject_id'],
            term: (int) $data['term'],
            topics: (string) $data['topics'],
            activityCount: (int) ($data['activity_count'] ?? 4),
        ));

        return response()->json([
            'activities' => $view->activities,
            'totalWeight' => $view->totalWeight,
            'notice' => $view->notice,
            'remainingQuota' => $view->remainingQuota,
        ]);
    }

    public function announcementDraft(Request $request, DraftAnnouncementHandler $handler): JsonResponse
    {
        $data = $request->validate([
            'topic' => ['required', 'string', 'max:600'],
            'audience' => ['required', 'string', 'max:120'],
            'tone' => ['nullable', Rule::in(['informative', 'reminder', 'urgent'])],
        ]);

        $view = $handler(new DraftAnnouncementCommand(
            accountId: (int) $request->user()->id,
            topic: (string) $data['topic'],
            audienceLabel: (string) $data['audience'],
            tone: (string) ($data['tone'] ?? 'informative'),
        ));

        return response()->json([
            'title' => $view->title,
            'body' => $view->body,
            'notice' => $view->notice,
            'remainingQuota' => $view->remainingQuota,
        ]);
    }

    public function summonsDraft(Request $request, DraftSummonsHandler $handler): JsonResponse
    {
        $data = $request->validate([
            'reason_category' => ['required', Rule::in(['academic', 'attendance', 'conduct', 'administrative', 'other'])],
            'key_points' => ['required', 'string', 'max:500'],
        ]);

        $view = $handler(new DraftSummonsCommand(
            accountId: (int) $request->user()->id,
            reasonCategory: (string) $data['reason_category'],
            keyPoints: (string) $data['key_points'],
        ));

        return response()->json([
            'detail' => $view->detail,
            'notice' => $view->notice,
            'remainingQuota' => $view->remainingQuota,
        ]);
    }

    public function sectionRiskSummary(Request $request, SummarizeSectionRiskHandler $handler): JsonResponse
    {
        $data = $request->validate([
            'school_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'term' => ['nullable', 'integer', 'min:1', 'max:3'],
        ]);

        $view = $handler(new SummarizeSectionRiskCommand(
            accountId: (int) $request->user()->id,
            schoolYearId: (int) $data['school_year_id'],
            sectionId: (int) $data['section_id'],
            term: isset($data['term']) ? (int) $data['term'] : null,
        ));

        return response()->json([
            'summary' => $view->summary,
            'insufficientData' => $view->insufficientData,
            'metrics' => $view->metrics,
            'notice' => $view->notice,
            'remainingQuota' => $view->remainingQuota,
        ]);
    }
}
