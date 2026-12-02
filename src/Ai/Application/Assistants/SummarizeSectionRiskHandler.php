<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

use AulaX\Ai\Application\DTO\SectionRiskSummaryView;
use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\NotFound;

/**
 * Generates an AI pedagogical risk summary for a section using EXCLUSIVELY
 * anonymous aggregate statistics — zero student names or IDs (F2-14,
 * AIA-R06.1, AIA-R06.2, AIA-R01.3).
 */
final readonly class SummarizeSectionRiskHandler
{
    public const int MAX_CHARS = 3000;

    public function __construct(
        private AiAccess $access,
        private AiAcademicContextPort $context,
        private AiExecutionGuard $guard,
    ) {}

    public function __invoke(SummarizeSectionRiskCommand $command): SectionRiskSummaryView
    {
        $scope = $this->access->policyFor($command->accountId);
        $scope->assertCanUseAi();

        if ($command->term !== null && ($command->term < 1 || $command->term > 3)) {
            throw BusinessRuleViolation::onField('term', 'El lapso debe estar entre 1 y 3.');
        }

        $section = $this->context->findSection($command->schoolYearId, $command->sectionId)
            ?? throw new NotFound('Esa sección no existe.');

        $scope->assertCanAccessSectionAsGuideOrManager($section['id'], $section['gradeCode']);

        $metrics = $this->context->anonymousSectionMetrics($command->schoolYearId, $section['id'], $command->term);

        if ($metrics['studentCount'] === 0 || ($metrics['evaluatedCount'] === 0 && $metrics['attendanceSessions'] === 0)) {
            return new SectionRiskSummaryView(
                summary: 'Esta sección aún no cuenta con registros académicos ni de asistencia suficientes para generar un diagnóstico pedagógico.',
                insufficientData: true,
                metrics: $metrics,
                notice: AiExecutionGuard::HUMAN_REVIEW_NOTICE,
                remainingQuota: 0,
            );
        }

        $periodLabel = $command->term !== null ? "Lapso {$command->term}" : 'Acumulado anual';
        $subjectLines = array_map(
            fn (array $s) => sprintf('- %s: %d evaluados, %d reprobados (%.1f %%)', $s['subjectName'], $s['evaluated'], $s['failed'], $s['failurePercent']),
            $metrics['subjectFailureRates'],
        );
        $literalLines = [];

        foreach ($metrics['literalDistribution'] as $literal => $count) {
            $literalLines[] = "{$literal}: {$count}";
        }

        $system = 'Eres un asesor pedagógico de educación básica y media en Venezuela. '
            .'A partir únicamente de indicadores estadísticos agregados (sin datos individuales), redacta en texto plano un diagnóstico claro y 3 recomendaciones pedagógicas concretas.';

        $userPrompt = implode("\n", array_filter([
            "Sección: {$section['label']} (nivel: {$metrics['level']}). Período: {$periodLabel}.",
            "Matrícula activa en la sección: {$metrics['studentCount']} estudiantes.",
            "Registros evaluados: {$metrics['evaluatedCount']}.",
            $metrics['averageScore'] !== null ? sprintf('Promedio general de sección: %.2f / 20.', $metrics['averageScore']) : null,
            $metrics['level'] === 'media_general' ? "Registros reprobados (< 10): {$metrics['failingCount']}." : null,
            $literalLines !== [] ? 'Distribución de literales: '.implode(', ', $literalLines).'.' : null,
            $subjectLines !== [] ? "Desglose por materia:\n".implode("\n", $subjectLines) : null,
            "Sesiones de asistencia registradas: {$metrics['attendanceSessions']}.",
            "Estudiantes con asistencia efectiva < 75 % (riesgo LOE): {$metrics['attendanceAtRiskCount']}.",
        ]));

        $outcome = $this->guard->execute(
            accountId: $command->accountId,
            feature: AiFeature::SectionRiskSummary,
            systemInstruction: $system,
            userPrompt: $userPrompt,
            map: new PseudonymMap,
            maxOutputChars: self::MAX_CHARS,
        );

        return new SectionRiskSummaryView(
            summary: mb_substr(trim($outcome['text']), 0, self::MAX_CHARS),
            insufficientData: false,
            metrics: $metrics,
            notice: AiExecutionGuard::HUMAN_REVIEW_NOTICE,
            remainingQuota: $outcome['remainingQuota'],
        );
    }
}
