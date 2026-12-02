<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

use AulaX\Ai\Application\DTO\EvaluationPlanDraftView;
use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\AiServiceUnavailable;
use AulaX\Ai\Domain\EvaluationPlanSuggestion;
use AulaX\Ai\Domain\PseudonymizedPrompt;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\NotFound;

/**
 * Suggests an editable Media General evaluation plan (2..8 activities summing
 * to exactly 100.00 %, coherent with SPEC-011 EVA-R01) without modifying real
 * plans (F2-12, AIA-R04.1, R04.2).
 */
final readonly class SuggestEvaluationPlanHandler
{
    public function __construct(
        private AiAccess $access,
        private AiAcademicContextPort $context,
        private AiExecutionGuard $guard,
    ) {}

    public function __invoke(SuggestEvaluationPlanCommand $command): EvaluationPlanDraftView
    {
        $scope = $this->access->policyFor($command->accountId);
        $scope->assertCanUseAi();

        if ($command->term < 1 || $command->term > 3) {
            throw BusinessRuleViolation::onField('term', 'El lapso debe estar entre 1 y 3.');
        }

        if ($command->activityCount < EvaluationPlanSuggestion::MIN_ACTIVITIES || $command->activityCount > EvaluationPlanSuggestion::MAX_ACTIVITIES) {
            throw BusinessRuleViolation::onField('activity_count', 'Indica entre 2 y 8 actividades.');
        }

        $topics = trim($command->topics);

        if ($topics === '' || mb_strlen($topics) > 1000) {
            throw BusinessRuleViolation::onField('topics', 'Describe los contenidos o competencias a evaluar (máximo 1 000 caracteres).');
        }

        $section = $this->context->findSection($command->schoolYearId, $command->sectionId)
            ?? throw new NotFound('Esa sección no existe.');

        if ($section['level'] !== 'media_general') {
            throw BusinessRuleViolation::onField('section_id', 'Los planes de evaluación ponderados aplican únicamente a Educación Media General.');
        }

        $subjectName = $this->context->subjectNameInCurriculum($command->schoolYearId, $section['gradeCode'], $command->subjectId)
            ?? throw new NotFound('Esa materia no pertenece al pensum de ese grado.');

        $scope->assertCanAccessSectionSubject($section['id'], $section['gradeCode'], $command->subjectId);

        $system = 'Eres un asesor curricular venezolano de Educación Media General. '
            .'Devuelve EXCLUSIVAMENTE un objeto JSON válido con la clave "activities", que contiene una lista exacta de actividades con las claves '
            .'"name" (string <= 120 chars), "description" (string <= 300 chars) y "weight" (número positivo). '
            .'La suma de "weight" debe ser exactamente 100.';

        $userPrompt = implode("\n", [
            "Grado: {$section['gradeName']} (Media General). Materia: {$subjectName}. Lapso: {$command->term}.",
            "Cantidad exacta de actividades solicitadas: {$command->activityCount}.",
            "Contenidos y competencias a evaluar: {$topics}",
        ]);

        $outcome = $this->guard->execute(
            accountId: $command->accountId,
            feature: AiFeature::EvaluationPlan,
            systemInstruction: $system,
            userPrompt: $userPrompt,
            map: new PseudonymMap,
            maxOutputChars: 3000,
            responseFormat: PseudonymizedPrompt::FORMAT_JSON,
        );

        $decoded = self::decodeActivities($outcome['text']);
        $validated = EvaluationPlanSuggestion::fromRaw($decoded);

        return new EvaluationPlanDraftView(
            activities: array_map(fn (array $item) => [
                'name' => $item['name'],
                'description' => $item['description'],
                'weight' => $item['weight'],
            ], $validated->activities),
            totalWeight: $validated->totalWeight(),
            notice: AiExecutionGuard::HUMAN_REVIEW_NOTICE,
            remainingQuota: $outcome['remainingQuota'],
        );
    }

    /**
     * @return list<array{name: string, description?: string, weight: int|float|string}>
     *
     * @throws AiServiceUnavailable
     */
    private static function decodeActivities(string $raw): array
    {
        $clean = trim($raw);

        if (preg_match('/```(?:json)?\s*(.*?)\s*```/s', $clean, $matches) === 1) {
            $clean = trim($matches[1]);
        }

        $decoded = json_decode($clean, true);

        if (! is_array($decoded)) {
            throw AiServiceUnavailable::create('La respuesta del asistente no tuvo el formato esperado. Intenta nuevamente.');
        }

        $list = isset($decoded['activities']) && is_array($decoded['activities'])
            ? $decoded['activities']
            : (array_is_list($decoded) ? $decoded : null);

        if (! is_array($list)) {
            throw AiServiceUnavailable::create('La respuesta del asistente no incluyó actividades válidas. Intenta nuevamente.');
        }

        return array_values(array_filter($list, 'is_array'));
    }
}
