<?php

declare(strict_types=1);

namespace AulaX\Attendance\Application\RecordSession;

final readonly class RecordedSessionView
{
    public function __construct(
        public int $sessionId,
        public int $term,
        public string $occurredOn,
        public bool $wasUpdated,
        public bool $wasClosedTermCorrection,
        public int $totalRecorded,
    ) {}
}
