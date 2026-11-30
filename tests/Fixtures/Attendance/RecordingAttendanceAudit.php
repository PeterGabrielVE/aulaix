<?php

declare(strict_types=1);

namespace Tests\Fixtures\Attendance;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditTrail;

final class RecordingAttendanceAudit implements AuditTrail
{
    /** @var list<AuditEvent> */
    public array $events = [];

    public function record(AuditEvent $event): void
    {
        $this->events[] = $event;
    }

    public function recordForPlatform(AuditEvent $event): void
    {
        $this->events[] = $event;
    }
}
