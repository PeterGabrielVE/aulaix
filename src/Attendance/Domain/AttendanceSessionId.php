<?php

declare(strict_types=1);

namespace AulaX\Attendance\Domain;

use InvalidArgumentException;

final readonly class AttendanceSessionId
{
    private function __construct(public int $value)
    {
        if ($value <= 0) {
            throw new InvalidArgumentException('Attendance session id must be positive.');
        }
    }

    public static function fromInt(int $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
