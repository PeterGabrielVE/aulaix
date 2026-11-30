<?php

declare(strict_types=1);

namespace Tests\Fixtures\Documents;

use AulaX\Documents\Application\DTO\InstitutionHeaderData;
use AulaX\Documents\Application\DTO\SignatureBlockData;
use AulaX\Documents\Application\Port\InstitutionFacts;

final class FakeInstitutionFacts implements InstitutionFacts
{
    /** @var list<string> */
    public array $missingNotices = [];

    public ?string $deaCode = 'S1234D';

    public string $name = 'Colegio Norte';

    public function header(): InstitutionHeaderData
    {
        return new InstitutionHeaderData(
            name: $this->name,
            deaCode: $this->deaCode,
            rif: 'J-12345678-9',
            location: 'Chacao, Chacao, Miranda',
            address: 'Av. Principal',
            phone: '0212-5550101',
            email: 'info@norte.edu.ve',
            logoDataUri: null,
            directorSignature: new SignatureBlockData('Dirección', 'Prof. María', 'Directora', null),
            secretarySignature: null,
            missingNotices: $this->missingNotices,
        );
    }

    public function missingNotices(): array
    {
        return $this->missingNotices;
    }

    public function verificationUrlFor(string $code): string
    {
        return "https://norte.aulax.test/verificar/{$code}";
    }
}
