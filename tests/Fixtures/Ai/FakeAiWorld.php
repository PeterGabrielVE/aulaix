<?php

declare(strict_types=1);

namespace Tests\Fixtures\Ai;

use AulaX\Ai\Application\DTO\AiGenerationResult;
use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Application\Port\AiPolicyPort;
use AulaX\Ai\Application\Port\AiPromptGateway;
use AulaX\Ai\Application\Port\AiUsageRepository;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\AiPolicy;
use AulaX\Ai\Domain\AiScopePolicy;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Ai\Domain\AiUsageEntry;
use AulaX\Ai\Domain\AiUsageStatus;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use AulaX\Shared\Domain\Clock;
use DateTimeImmutable;

/**
 * In-memory test double for all Ai Application ports (Q-01, PSR-4).
 * Records every PseudonymizedPrompt sent so tests assert zero PII leakage.
 */
final class FakeAiWorld implements AiAcademicContextPort, AiAccess, AiPolicyPort, AiPromptGateway, AiUsageRepository, Clock
{
    public DateTimeImmutable $now;

    public bool $aiEnabled = true;

    public int $monthlyQuota = 500;

    public bool $gatewayUnavailable = false;

    /** @var array<int, AiScopePolicy> */
    public array $policies = [];

    /** @var ?array{id: int, name: string, openTerm: ?int} */
    public ?array $activeYear = ['id' => 1, 'name' => '2026-2027', 'openTerm' => 1];

    /** @var list<array<string, mixed>> */
    public array $sections = [];

    /** @var array<string, array<string, mixed>> "sectionId:studentId" => context */
    public array $studentContexts = [];

    /** @var array<string, string> "gradeCode:subjectId" => name */
    public array $curriculumSubjects = [];

    /** @var array<int, array<string, mixed>> sectionId => anonymous metrics */
    public array $sectionMetrics = [];

    /** @var list<PseudonymizedPrompt> */
    public array $capturedPrompts = [];

    /** @var list<AiUsageEntry> */
    public array $usageEntries = [];

    /** @var array<string, string> feature value => canned response */
    public array $responses = [];

    public function __construct(?DateTimeImmutable $now = null)
    {
        $this->now = $now ?? new DateTimeImmutable('2026-12-02 10:00:00');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function policyFor(int $accountId): AiScopePolicy
    {
        return $this->policies[$accountId] ?? new AiScopePolicy([], []);
    }

    public function forActiveInstitution(string $periodMonth): AiPolicy
    {
        return AiPolicy::of($this->aiEnabled, $this->monthlyQuota, $periodMonth);
    }

    public function generate(PseudonymizedPrompt $prompt): AiGenerationResult
    {
        $this->capturedPrompts[] = $prompt;

        if ($this->gatewayUnavailable) {
            throw AiServiceUnavailable::create();
        }

        $text = $this->responses[$prompt->feature->value] ?? match ($prompt->feature) {
            AiFeature::DescriptiveReport => '[ESTUDIANTE_1] demuestra compromiso y participación activa en el aula.',
            AiFeature::EvaluationPlan => json_encode([
                'activities' => [
                    ['name' => 'Evaluación diagnóstica', 'description' => 'Indagación inicial.', 'weight' => 20],
                    ['name' => 'Taller en equipo', 'description' => 'Resolución práctica.', 'weight' => 30],
                    ['name' => 'Prueba escrita', 'description' => 'Cierre de contenidos.', 'weight' => 50],
                ],
            ], JSON_THROW_ON_ERROR),
            AiFeature::AnnouncementDraft => json_encode([
                'title' => 'Reunión informativa del primer lapso',
                'body' => 'Estimados representantes, les invitamos a la reunión general del plantel este viernes a las 8:00 a.m.',
            ], JSON_THROW_ON_ERROR),
            AiFeature::SummonsDraft => 'Solicitamos su presencia en el plantel para conversar sobre el seguimiento académico y acordar estrategias de apoyo.',
            AiFeature::SectionRiskSummary => 'La sección requiere acompañamiento focalizado en asistencia y refuerzo en las materias con mayor reprobación.',
        };

        return new AiGenerationResult(
            text: $text,
            provider: 'fake',
            model: 'fake-gemini-2.5-flash',
            inputTokens: 120,
            outputTokens: 80,
            latencyMs: 42,
        );
    }

    public function record(AiUsageEntry $entry): void
    {
        $this->usageEntries[] = $entry;
    }

    public function countCompletedInMonth(string $periodMonth): int
    {
        return count(array_filter(
            $this->usageEntries,
            fn (AiUsageEntry $e) => $e->periodMonth === $periodMonth && $e->status === AiUsageStatus::Completed,
        ));
    }

    public function summaryForMonth(string $periodMonth): array
    {
        $completed = 0;
        $failed = 0;
        $blocked = 0;
        $byFeature = [];

        foreach ($this->usageEntries as $entry) {
            if ($entry->periodMonth !== $periodMonth) {
                continue;
            }

            if ($entry->status === AiUsageStatus::Completed) {
                $completed++;
                $byFeature[$entry->feature->value] = ($byFeature[$entry->feature->value] ?? 0) + 1;
            } elseif ($entry->status === AiUsageStatus::Failed) {
                $failed++;
            } else {
                $blocked++;
            }
        }

        return compact('completed', 'failed', 'blocked', 'byFeature');
    }

    public function activeSchoolYear(): ?array
    {
        return $this->activeYear;
    }

    public function activeYearSections(int $schoolYearId): array
    {
        return $this->sections;
    }

    public function findSection(int $schoolYearId, int $sectionId): ?array
    {
        foreach ($this->sections as $section) {
            if ($section['id'] === $sectionId) {
                return [
                    'id' => $section['id'],
                    'schoolYearId' => $schoolYearId,
                    'gradeCode' => $section['gradeCode'],
                    'gradeName' => $section['gradeName'],
                    'level' => $section['level'],
                    'letter' => $section['letter'],
                    'label' => $section['label'],
                ];
            }
        }

        return null;
    }

    public function studentPedagogicalContext(int $schoolYearId, int $sectionId, int $studentId): ?array
    {
        return $this->studentContexts["{$sectionId}:{$studentId}"] ?? null;
    }

    public function subjectNameInCurriculum(int $schoolYearId, string $gradeCode, int $subjectId): ?string
    {
        return $this->curriculumSubjects["{$gradeCode}:{$subjectId}"] ?? null;
    }

    public function anonymousSectionMetrics(int $schoolYearId, int $sectionId, ?int $term): array
    {
        return $this->sectionMetrics[$sectionId] ?? [
            'studentCount' => 0,
            'evaluatedCount' => 0,
            'level' => 'media_general',
            'averageScore' => null,
            'failingCount' => 0,
            'literalDistribution' => [],
            'subjectFailureRates' => [],
            'attendanceSessions' => 0,
            'attendanceAtRiskCount' => 0,
        ];
    }
}
