<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

use AulaX\Ai\Application\DTO\SummonsDraftView;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Drafts an editable plain-text summons detail (<= 500 chars, coherent with
 * SPEC-019 NOT-R05) without creating or sending the summons (F2-13, AIA-R05.2).
 */
final readonly class DraftSummonsHandler
{
    public const int MAX_CHARS = 500;

    private const array CATEGORIES = [
        'academic' => 'académico',
        'attendance' => 'asistencia',
        'conduct' => 'convivencia y conducta',
        'administrative' => 'administrativo',
        'other' => 'otro motivo institucional',
    ];

    public function __construct(
        private AiAccess $access,
        private AiExecutionGuard $guard,
    ) {}

    public function __invoke(DraftSummonsCommand $command): SummonsDraftView
    {
        $scope = $this->access->policyFor($command->accountId);
        $scope->assertCanDraftSummons();

        if (! isset(self::CATEGORIES[$command->reasonCategory])) {
            throw BusinessRuleViolation::onField('reason_category', 'Elige una categoría válida para la citación.');
        }

        $keyPoints = trim($command->keyPoints);

        if ($keyPoints === '' || mb_strlen($keyPoints) > 500) {
            throw BusinessRuleViolation::onField('key_points', 'Indica los puntos clave de la citación (máximo 500 caracteres).');
        }

        $system = 'Eres un coordinador escolar venezolano redactando el detalle formal y respetuoso de una citación a representante en un plantel. '
            .'Devuelve texto plano sin markdown ni encabezados, máximo 500 caracteres, enfocado en el acompañamiento conjunto y sin datos personales ni médicos.';

        $userPrompt = implode("\n", [
            'Motivo de la citación: '.self::CATEGORIES[$command->reasonCategory].'.',
            "Puntos clave a tratar: {$keyPoints}",
        ]);

        $outcome = $this->guard->execute(
            accountId: $command->accountId,
            feature: AiFeature::SummonsDraft,
            systemInstruction: $system,
            userPrompt: $userPrompt,
            map: new PseudonymMap,
            maxOutputChars: self::MAX_CHARS,
        );

        return new SummonsDraftView(
            detail: mb_substr(trim($outcome['text']), 0, self::MAX_CHARS),
            notice: AiExecutionGuard::HUMAN_REVIEW_NOTICE,
            remainingQuota: $outcome['remainingQuota'],
        );
    }
}
