<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

interface ReceiptPdfRenderer
{
    /**
     * Renders an immutable non-fiscal internal payment receipt PDF (PAG-R06.1).
     *
     * @param  array{
     *     formattedNumber: string,
     *     issuedAt: string,
     *     institutionName: string,
     *     institutionRif: ?string,
     *     institutionAddress: ?string,
     *     logoDataUri: ?string,
     *     studentName: string,
     *     studentIdentification: string,
     *     studentSectionLabel: ?string,
     *     methodLabel: string,
     *     currency: string,
     *     originalAmountFormatted: string,
     *     exchangeRateFormatted: ?string,
     *     usdEquivalentFormatted: string,
     *     reference: ?string,
     *     paidOn: string,
     *     items: list<array{description: string, periodKey: string, amountUsdFormatted: string}>,
     *     legend: string
     * }  $data
     */
    public function render(array $data): string;
}

