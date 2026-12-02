<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Application\DownloadStudentDocument;

final readonly class PortalPdfDownload
{
    public function __construct(
        public string $bytes,
        public string $filename,
    ) {}
}
