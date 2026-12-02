<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;

/**
 * Institution AI policy for a calendar month (AIA-R02.1, R02.2, R02.5).
 */
final readonly class AiPolicy
{
    public const int DEFAULT_MONTHLY_QUOTA = 500;

    public const int MAX_MONTHLY_QUOTA = 100_000;

    private function __construct(
        public bool $enabled,
        public int $monthlyQuota,
        public string $periodMonth,
    ) {}

    public static function of(bool $enabled, int $monthlyQuota, string $periodMonth): self
    {
        if ($monthlyQuota < 0 || $monthlyQuota > self::MAX_MONTHLY_QUOTA) {
            throw BusinessRuleViolation::onField(
                'ai_monthly_quota',
                'La cuota mensual de IA debe estar entre 0 y '.self::MAX_MONTHLY_QUOTA.'.',
            );
        }

        if (preg_match('/^\d{4}-\d{2}$/', $periodMonth) !== 1) {
            throw BusinessRuleViolation::onField('period_month', 'El período mensual debe tener formato AAAA-MM.');
        }

        return new self($enabled, $monthlyQuota, $periodMonth);
    }

    /**
     * @throws AiDisabledForInstitution
     * @throws AiQuotaExceeded
     */
    public function assertCanConsume(int $completedThisMonth): void
    {
        if (! $this->enabled) {
            throw AiDisabledForInstitution::create();
        }

        if ($completedThisMonth >= $this->monthlyQuota) {
            throw AiQuotaExceeded::forMonth($this->periodMonth, $this->monthlyQuota);
        }
    }

    public function remaining(int $completedThisMonth): int
    {
        return max(0, $this->monthlyQuota - max(0, $completedThisMonth));
    }
}
