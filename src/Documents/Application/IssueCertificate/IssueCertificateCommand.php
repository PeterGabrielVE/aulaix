<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\IssueCertificate;

use AulaX\Documents\Domain\DocumentKind;

final readonly class IssueCertificateCommand
{
    public function __construct(
        public int $studentId,
        public DocumentKind $kind,
        public ?int $schoolYearId = null,
        public ?int $validityDays = null,
        public ?string $goodConductNote = null,
        public bool $graduationOnly = false,
    ) {}
}
