<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Port;

/**
 * Extensible external delivery channel port (email today; WhatsApp in F6-06,
 * SPEC-019 ADR 0017). Implementations must dispatch asynchronously after commit
 * and respect multi-tenant isolation (RLT-R03.2, RSP-R08.5).
 */
interface DeliveryChannel
{
    public function dispatchEmail(
        string $recipientEmail,
        string $recipientName,
        ?int $recipientAccountId,
        string $category,
        string $title,
        string $body,
        ?string $actionPath,
    ): void;
}
