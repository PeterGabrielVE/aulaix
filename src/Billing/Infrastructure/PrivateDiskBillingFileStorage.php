<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure;

use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Domain\Exception\InvalidReceiptEvidence;
use AulaX\Shared\Domain\InstitutionId;
use AulaX\Tenancy\Application\CurrentTenant;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;
use LogicException;

/**
 * Private institution-scoped storage for payment evidence and immutable receipt
 * PDFs (PAG-NF02, S-09). Validates real magic bytes before writing and rejects
 * any path outside the active institution's billing folder.
 */
final readonly class PrivateDiskBillingFileStorage implements BillingFileStorage
{
    public function __construct(
        private Filesystem $disk,
        private CurrentTenant $tenant,
    ) {}

    public function storeEvidence(string $rawBytes): array
    {
        $bytes = strlen($rawBytes);

        if ($bytes === 0 || $bytes > self::MAX_EVIDENCE_BYTES) {
            throw InvalidReceiptEvidence::create('El comprobante está vacío o supera el tamaño máximo de 5 MB.');
        }

        [$mime, $ext] = self::detectAllowedEvidenceType($rawBytes);
        $path = $this->baseFolder($this->institution()).'evidence/'.Str::random(40).'.'.$ext;

        if (! $this->disk->put($path, $rawBytes)) {
            throw new LogicException("No se pudo almacenar el comprobante en {$path}.");
        }

        return ['path' => $path, 'mime' => $mime, 'bytes' => $bytes];
    }

    public function storeReceiptPdf(string $pdfBytes): string
    {
        $path = $this->baseFolder($this->institution()).'receipts/'.Str::random(40).'.pdf';

        if (! $this->disk->put($path, $pdfBytes)) {
            throw new LogicException("No se pudo almacenar el recibo PDF en {$path}.");
        }

        return $path;
    }

    public function read(string $path): ?string
    {
        if (! $this->isOwn($path)) {
            return null;
        }

        return $this->disk->get($path);
    }

    /**
     * Inspects magic bytes for PNG, JPEG, WEBP or PDF without trusting filenames or client MIME.
     *
     * @return array{0: string, 1: string} [mime, extension]
     */
    private static function detectAllowedEvidenceType(string $bytes): array
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return ['image/png', 'png'];
        }

        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return ['image/jpeg', 'jpg'];
        }

        if (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return ['image/webp', 'webp'];
        }

        if (str_starts_with($bytes, '%PDF-')) {
            return ['application/pdf', 'pdf'];
        }

        throw InvalidReceiptEvidence::create();
    }

    private function isOwn(string $path): bool
    {
        $institution = $this->tenant->institutionId();

        return $institution !== null
            && preg_match('#^'.preg_quote($this->baseFolder($institution), '#').'(?:evidence|receipts)/[A-Za-z0-9]{40}\.(?:pdf|png|jpg|webp)$#D', $path) === 1;
    }

    private function baseFolder(InstitutionId $institution): string
    {
        return 'institutions/'.$institution->value.'/billing/';
    }

    private function institution(): InstitutionId
    {
        return $this->tenant->institutionId()
            ?? throw new LogicException('Billing file storage requires an active institution.');
    }
}

