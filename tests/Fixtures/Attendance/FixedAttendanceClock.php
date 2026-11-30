<?php

declare(strict_types=1);

namespace Tests\Fixtures\Attendance;

use AulaX\Shared\Domain\Clock;
use DateTimeImmutable;

final class FixedAttendanceClock implements Clock
{
    public function __construct(public DateTimeImmutable $now) {}

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
