<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\DTO;

final readonly class DownloadedBillingFile
{
    public function __construct(
        public string $bytes,
        public string $mime,
        public string $filename,
    ) {}
}

