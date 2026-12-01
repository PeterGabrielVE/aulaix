<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Target audience specification for an institution announcement
 * (SPEC-019 NOT-R06.1, R06.2).
 */
final readonly class AnnouncementAudience
{
    public const string TYPE_INSTITUTION = 'institution';

    public const string TYPE_LEVEL = 'level';

    public const string TYPE_GRADE = 'grade';

    public const string TYPE_SECTION = 'section';

    public const string ROLES_GUARDIANS = 'guardians';

    public const string ROLES_TEACHERS = 'teachers';

    public const string ROLES_BOTH = 'both';

    private function __construct(
        public string $type,
        public ?string $level,
        public ?string $grade,
        public ?int $sectionId,
        public string $targetRoles,
    ) {}

    /**
     * @throws BusinessRuleViolation
     */
    public static function of(
        string $type,
        string $targetRoles,
        ?string $level = null,
        ?string $grade = null,
        ?int $sectionId = null,
    ): self {
        $type = trim($type);
        $targetRoles = trim($targetRoles);

        if (! in_array($type, [self::TYPE_INSTITUTION, self::TYPE_LEVEL, self::TYPE_GRADE, self::TYPE_SECTION], true)) {
            throw BusinessRuleViolation::onField('audience_type', 'La audiencia del comunicado no es válida.');
        }

        if (! in_array($targetRoles, [self::ROLES_GUARDIANS, self::ROLES_TEACHERS, self::ROLES_BOTH], true)) {
            throw BusinessRuleViolation::onField('target_roles', 'Los destinatarios del comunicado no son válidos.');
        }

        $cleanLevel = $level !== null && trim($level) !== '' ? trim($level) : null;
        $cleanGrade = $grade !== null && trim($grade) !== '' ? trim($grade) : null;

        if ($type === self::TYPE_INSTITUTION) {
            return new self($type, null, null, null, $targetRoles);
        }

        if ($type === self::TYPE_LEVEL) {
            if ($cleanLevel === null) {
                throw BusinessRuleViolation::onField('audience_level', 'Elige el nivel educativo destinatario.');
            }

            return new self($type, $cleanLevel, null, null, $targetRoles);
        }

        if ($type === self::TYPE_GRADE) {
            if ($cleanGrade === null) {
                throw BusinessRuleViolation::onField('audience_grade', 'Elige el grado destinatario.');
            }

            return new self($type, null, $cleanGrade, null, $targetRoles);
        }

        if ($sectionId === null || $sectionId <= 0) {
            throw BusinessRuleViolation::onField('audience_section_id', 'Elige la sección destinataria.');
        }

        return new self($type, null, $cleanGrade, $sectionId, $targetRoles);
    }

    public static function reconstitute(
        string $type,
        ?string $level,
        ?string $grade,
        ?int $sectionId,
        string $targetRoles,
    ): self {
        return new self($type, $level, $grade, $sectionId, $targetRoles);
    }
}
