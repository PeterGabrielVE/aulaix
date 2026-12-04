<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

final readonly class FeeConcept
{
    public const string SCOPE_ALL = 'all';

    public const string SCOPE_LEVELS = 'levels';

    public const string SCOPE_GRADES = 'grades';

    private const array VALID_SCOPES = [self::SCOPE_ALL, self::SCOPE_LEVELS, self::SCOPE_GRADES];

    /**
     * @param  list<string>  $scopeValues
     */
    public function __construct(
        public ?int $id,
        public int $schoolYearId,
        public string $name,
        public FeeConceptType $type,
        public MoneyUsd $amountUsd,
        public string $scopeType,
        public array $scopeValues,
        public ?int $dueDay,
        public bool $active = true,
    ) {
        $trimmed = trim($name);

        if ($trimmed === '' || mb_strlen($trimmed) > 120) {
            throw BusinessRuleViolation::onField('name', 'El nombre del concepto es obligatorio y no puede superar 120 caracteres.');
        }

        if (! $amountUsd->isPositive()) {
            throw BusinessRuleViolation::onField('amount_usd', 'El monto del concepto debe ser mayor que cero.');
        }

        if (! in_array($scopeType, self::VALID_SCOPES, true)) {
            throw BusinessRuleViolation::onField('scope_type', 'El alcance del concepto no es válido.');
        }

        if ($scopeType !== self::SCOPE_ALL && $scopeValues === []) {
            throw BusinessRuleViolation::onField('scope_values', 'Selecciona al menos un nivel o grado para el alcance indicado.');
        }

        if ($type === FeeConceptType::Monthly) {
            if ($dueDay === null || $dueDay < 1 || $dueDay > 28) {
                throw BusinessRuleViolation::onField('due_day', 'Las mensualidades requieren un día de vencimiento entre 1 y 28.');
            }
        } elseif ($dueDay !== null && ($dueDay < 1 || $dueDay > 28)) {
            throw BusinessRuleViolation::onField('due_day', 'El día de vencimiento debe estar entre 1 y 28.');
        }
    }

    /**
     * @param  list<string>  $scopeValues
     */
    public static function create(
        int $schoolYearId,
        string $name,
        FeeConceptType $type,
        MoneyUsd $amountUsd,
        string $scopeType = self::SCOPE_ALL,
        array $scopeValues = [],
        ?int $dueDay = null,
    ): self {
        return new self(
            id: null,
            schoolYearId: $schoolYearId,
            name: trim($name),
            type: $type,
            amountUsd: $amountUsd,
            scopeType: $scopeType,
            scopeValues: $scopeType === self::SCOPE_ALL ? [] : array_values(array_unique($scopeValues)),
            dueDay: $dueDay,
            active: true,
        );
    }

    public function appliesToStudent(string $level, string $gradeCode): bool
    {
        return match ($this->scopeType) {
            self::SCOPE_ALL => true,
            self::SCOPE_LEVELS => in_array($level, $this->scopeValues, true),
            self::SCOPE_GRADES => in_array($gradeCode, $this->scopeValues, true),
            default => false,
        };
    }

    /**
     * @param  list<string>  $scopeValues
     */
    public function edit(
        string $name,
        FeeConceptType $type,
        MoneyUsd $amountUsd,
        string $scopeType,
        array $scopeValues,
        ?int $dueDay,
    ): self {
        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            name: trim($name),
            type: $type,
            amountUsd: $amountUsd,
            scopeType: $scopeType,
            scopeValues: $scopeType === self::SCOPE_ALL ? [] : array_values(array_unique($scopeValues)),
            dueDay: $dueDay,
            active: $this->active,
        );
    }

    public function withActive(bool $active): self
    {
        return new self(
            id: $this->id,
            schoolYearId: $this->schoolYearId,
            name: $this->name,
            type: $this->type,
            amountUsd: $this->amountUsd,
            scopeType: $this->scopeType,
            scopeValues: $this->scopeValues,
            dueDay: $this->dueDay,
            active: $active,
        );
    }
}

