<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\Port\QrCodeGenerator;

final class FakeQrCodeGenerator implements QrCodeGenerator
{
    /** @var list<string> */
    public array $urls = [];

    public function toDataUri(string $url): string
    {
        $this->urls[] = $url;

        return 'data:image/svg+xml;base64,'.base64_encode($url);
    }
}
