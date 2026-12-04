<?php

declare(strict_types=1);

namespace AulaX\Billing\Domain;

use AulaX\Shared\Domain\BusinessRuleViolation;
use DateTimeImmutable;

final readonly class BillingSettings
{
    public const int MAX_INSTRUCTIONS_LENGTH = 2000;

    public function __construct(
        public ?ExchangeRate $exchangeRate,
        public ?DateTimeImmutable $exchangeRateUpdatedAt,
        public ?string $paymentInstructions,
        public int $nextReceiptNumber = 1,
        public ?int $updatedBy = null,
    ) {
        if ($nextReceiptNumber < 1) {
            throw BusinessRuleViolation::onField('next_receipt_number', 'El correlativo de recibos debe ser mayor o igual a 1.');
        }

        if ($paymentInstructions !== null && mb_strlen($paymentInstructions) > self::MAX_INSTRUCTIONS_LENGTH) {
            throw BusinessRuleViolation::onField('payment_instructions', 'Las instrucciones de pago no pueden superar los 2 000 caracteres.');
        }
    }

    public static function defaults(): self
    {
        return new self(
            exchangeRate: null,
            exchangeRateUpdatedAt: null,
            paymentInstructions: null,
            nextReceiptNumber: 1,
            updatedBy: null,
        );
    }

    public function update(
        ?ExchangeRate $exchangeRate,
        ?string $paymentInstructions,
        int $actorId,
        DateTimeImmutable $now,
    ): self {
        $cleanInstructions = $paymentInstructions !== null ? trim($paymentInstructions) : null;

        if ($cleanInstructions === '') {
            $cleanInstructions = null;
        }

        $rateChanged = $exchangeRate?->scaled !== $this->exchangeRate?->scaled;

        return new self(
            exchangeRate: $exchangeRate,
            exchangeRateUpdatedAt: $rateChanged ? ($exchangeRate !== null ? $now : null) : $this->exchangeRateUpdatedAt,
            paymentInstructions: $cleanInstructions,
            nextReceiptNumber: $this->nextReceiptNumber,
            updatedBy: $actorId,
        );
    }
}

