<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Settings;

final readonly class UpdateBillingSettingsCommand
{
    public function __construct(
        public int $actorId,
        public ?string $exchangeRateDecimal,
        public ?string $paymentInstructions,
    ) {}
}

