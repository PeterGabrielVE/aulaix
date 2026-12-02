<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

/**
 * Supported AI assistant capabilities in SPEC-021 (F2-11 – F2-14).
 */
enum AiFeature: string
{
    case DescriptiveReport = 'descriptive_report';
    case EvaluationPlan = 'evaluation_plan';
    case AnnouncementDraft = 'announcement_draft';
    case SummonsDraft = 'summons_draft';
    case SectionRiskSummary = 'section_risk_summary';

    public function label(): string
    {
        return match ($this) {
            self::DescriptiveReport => 'Informes y observaciones',
            self::EvaluationPlan => 'Planes de evaluación',
            self::AnnouncementDraft => 'Borradores de comunicados',
            self::SummonsDraft => 'Borradores de citaciones',
            self::SectionRiskSummary => 'Resumen pedagógico de sección',
        };
    }
}
