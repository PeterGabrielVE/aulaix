<?php

declare(strict_types=1);

namespace AulaX\Notifications\Domain;

interface SummonsRepository
{
    public function findById(SummonsId $id, bool $forUpdate = false): ?Summons;

    public function save(Summons $summons): SummonsId;

    /**
     * Lists summons visible in the active institution ordered by scheduled_at desc.
     *
     * @param  ?list<string>  $gradeCodes  Null = unrestricted.
     * @param  ?list<int>  $sectionIds  Null = unrestricted.
     * @param  ?list<int>  $studentIds  Null = unrestricted.
     * @return list<Summons>
     */
    public function listFiltered(
        ?string $status = null,
        ?array $gradeCodes = null,
        ?array $sectionIds = null,
        ?array $studentIds = null,
        ?int $createdBy = null,
    ): array;
}
