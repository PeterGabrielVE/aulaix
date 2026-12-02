<?php

declare(strict_types=1);

namespace AulaX\Ai\Application\Assistants;

use AulaX\Ai\Application\DTO\DescriptiveReportDraftView;
use AulaX\Ai\Application\Port\AiAcademicContextPort;
use AulaX\Ai\Application\Port\AiAccess;
use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\PseudonymMap;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\NotFound;

/**
 * Drafts an editable pedagogical report (Inicial) or literal observation
 * (Primaria) for one student in scope using strictly pseudonymized non-medical
 * context (F2-11, AIA-R01, AIA-R03.1 – R03.3). Never writes to Evaluation.
 */
final readonly class DraftDescriptiveReportHandler
{
    public const int MAX_CHARS = 5000;

    private const array VALID_PERIODS = ['1', '2', '3', 'final'];

    private const array VALID_LITERALS = ['A', 'B', 'C', 'D', 'E'];

    public function __construct(
        private AiAccess $access,
        private AiAcademicContextPort $context,
        private AiExecutionGuard $guard,
    ) {}

    public function __invoke(DraftDescriptiveReportCommand $command): DescriptiveReportDraftView
    {
        $scope = $this->access->policyFor($command->accountId);
        $scope->assertCanUseAi();

        if (! in_array($command->period, self::VALID_PERIODS, true)) {
            throw BusinessRuleViolation::onField('period', 'El período debe ser lapso 1, 2, 3 o final.');
        }

        $section = $this->context->findSection($command->schoolYearId, $command->sectionId)
            ?? throw new NotFound('Esa sección no existe.');

        if (! in_array($section['level'], ['inicial', 'primaria'], true)) {
            throw BusinessRuleViolation::onField('section_id', 'Los borradores de informes y observaciones aplican solo a Educación Inicial y Primaria.');
        }

        $scope->assertCanAccessSectionAsGuideOrManager($section['id'], $section['gradeCode']);

        $literal = $command->literal !== null && trim($command->literal) !== '' ? strtoupper(trim($command->literal)) : null;

        if ($section['level'] === 'primaria' && $literal !== null && ! in_array($literal, self::VALID_LITERALS, true)) {
            throw BusinessRuleViolation::onField('literal', 'El literal de Primaria debe estar entre A y E.');
        }

        $student = $this->context->studentPedagogicalContext($command->schoolYearId, $section['id'], $command->studentId)
            ?? throw new NotFound('Ese estudiante no está inscrito en la sección seleccionada.');

        $map = new PseudonymMap;
        $studentToken = $map->addStudent(
            givenNames: $student['givenNames'],
            familyNames: $student['familyNames'],
            identification: $student['identification'],
            address: $student['address'],
            emergencyPhone: $student['emergencyPhone'],
        );

        foreach ($student['guardians'] as $guardian) {
            $map->addGuardian(
                givenNames: $guardian['givenNames'],
                familyNames: $guardian['familyNames'],
                document: $guardian['document'],
                phone: $guardian['phone'],
                email: $guardian['email'],
            );
        }

        $levelLabel = $section['level'] === 'inicial' ? 'Educación Inicial' : 'Educación Primaria';
        $periodLabel = $command->period === 'final' ? 'cierre anual' : "lapso {$command->period}";
        $attendanceLine = $student['attendancePercentage'] !== null
            ? sprintf('Asistencia efectiva: %.1f %% (inasistencias injustificadas: %d).', $student['attendancePercentage'], $student['unjustifiedAbsences'])
            : 'Sin registros de asistencia suficientes todavía.';

        $literalLine = $section['level'] === 'primaria' && $literal !== null
            ? "Literal asignado: {$literal}."
            : '';

        $strengths = trim($command->strengths);
        $areas = trim($command->areasToImprove);

        $system = 'Eres un asistente pedagógico venezolano experto en redacción de informes descriptivos de Educación Inicial y observaciones cualitativas de Educación Primaria. '
            .'Redacta en español respetuoso, formativo y claro, en texto plano sin markdown, manteniendo el marcador del estudiante exactamente como aparece. No inventes datos médicos ni personales.';

        $userPrompt = implode("\n", array_filter([
            "Nivel: {$levelLabel}. Grado: {$section['gradeName']}. Período: {$periodLabel}.",
            "Estudiante: {$studentToken}.",
            $literalLine,
            $attendanceLine,
            $strengths !== '' ? "Fortalezas observadas por el docente: {$strengths}" : null,
            $areas !== '' ? "Áreas a reforzar indicadas por el docente: {$areas}" : null,
            'Redacta un borrador pedagógico conciso y constructivo (máximo 1200 caracteres).',
        ]));

        $outcome = $this->guard->execute(
            accountId: $command->accountId,
            feature: AiFeature::DescriptiveReport,
            systemInstruction: $system,
            userPrompt: $userPrompt,
            map: $map,
            maxOutputChars: self::MAX_CHARS,
        );

        return new DescriptiveReportDraftView(
            draft: mb_substr(trim($outcome['text']), 0, self::MAX_CHARS),
            notice: AiExecutionGuard::HUMAN_REVIEW_NOTICE,
            remainingQuota: $outcome['remainingQuota'],
        );
    }
}
