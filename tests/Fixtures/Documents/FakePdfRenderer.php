<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\DTO\CertificateData;
use AulaX\Documents\Application\DTO\ReportCardData;
use AulaX\Documents\Application\Port\PdfRenderer;

final class FakePdfRenderer implements PdfRenderer
{
    /** @var list<ReportCardData> */
    public array $reportCards = [];

    /** @var list<list<ReportCardData>> */
    public array $batches = [];

    /** @var list<CertificateData> */
    public array $certificates = [];

    public function renderReportCard(ReportCardData $data): string
    {
        $this->reportCards[] = $data;

        return "%PDF-1.4 report:{$data->studentFullName}:{$data->verificationCodeFormatted}";
    }

    public function renderBatchReportCards(array $cards): string
    {
        $this->batches[] = $cards;

        return '%PDF-1.4 batch:'.implode('|', array_map(fn (ReportCardData $card) => $card->studentFullName, $cards));
    }

    public function renderCertificate(CertificateData $data): string
    {
        $this->certificates[] = $data;

        return "%PDF-1.4 cert:{$data->kind->value}:{$data->studentFullName}:{$data->verificationCodeFormatted}";
    }
}
