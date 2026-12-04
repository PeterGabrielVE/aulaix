<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure;

use AulaX\Billing\Application\Port\ReceiptPdfRenderer;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\View\Factory as ViewFactory;

/**
 * Hardened Dompdf renderer for immutable internal payment receipts (ADR 0019):
 * remote loading, PHP and JavaScript disabled; all fields escaped via Blade `{{ }}`.
 */
final readonly class DomPdfReceiptRenderer implements ReceiptPdfRenderer
{
    public function __construct(
        private ViewFactory $views,
        private string $chrootPath,
    ) {}

    public function render(array $data): string
    {
        $html = $this->views->make('billing.receipt', ['receipt' => $data])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot($this->chrootPath);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}

