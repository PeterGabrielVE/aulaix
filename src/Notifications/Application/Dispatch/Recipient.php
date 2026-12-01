<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Dispatch;

/**
 * Normalized recipient DTO before deduplication (SPEC-019 NOT-R06.5).
 */
final readonly class Recipient
{
    public function __construct(
        public ?int $accountId,
        public ?string $email,
        public string $name,
    ) {}

    /**
     * @param  array{accountId: ?int, email: ?string, name: string}  $raw
     */
    public static function fromArray(array $raw): self
    {
        $accountId = $raw['accountId'] !== null && $raw['accountId'] > 0 ? $raw['accountId'] : null;
        $email = $raw['email'] !== null && trim($raw['email']) !== '' ? trim($raw['email']) : null;
        $name = trim($raw['name']) !== '' ? trim($raw['name']) : 'Usuario';

        return new self($accountId, $email, $name);
    }

    public function normalizedEmail(): ?string
    {
        return $this->email !== null ? mb_strtolower($this->email) : null;
    }
}
