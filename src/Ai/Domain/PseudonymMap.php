<?php

declare(strict_types=1);

namespace AulaX\Ai\Domain;

/**
 * Ephemeral in-memory correspondence between sensitive personal strings and
 * neutral tokens for a single AI request (ADR 0018, AIA-R01.1, R01.4).
 * Never persisted, logged or serialized.
 */
final class PseudonymMap
{
    /** @var list<array{needle: string, token: string}> */
    private array $replacements = [];

    /** @var array<string, string> token => authorized display name */
    private array $restorable = [];

    private int $studentSeq = 0;

    private int $guardianSeq = 0;

    private int $idSeq = 0;

    private int $contactSeq = 0;

    /**
     * Registers a student's identity fields (never health data) and returns
     * its assigned neutral token, e.g. [ESTUDIANTE_1].
     */
    public function addStudent(
        string $givenNames,
        string $familyNames,
        ?string $identification = null,
        ?string $address = null,
        ?string $emergencyPhone = null,
    ): string {
        $this->studentSeq++;
        $token = "[ESTUDIANTE_{$this->studentSeq}]";
        $fullName = trim("{$givenNames} {$familyNames}");
        $reversed = trim("{$familyNames}, {$givenNames}");

        if ($fullName !== '') {
            $this->restorable[$token] = $fullName;
            $this->addReplacement($fullName, $token);
        }

        if ($reversed !== '' && $reversed !== $fullName) {
            $this->addReplacement($reversed, $token);
        }

        $this->addNameParts($givenNames, $token);
        $this->addNameParts($familyNames, $token);

        if ($identification !== null && trim($identification) !== '') {
            $this->idSeq++;
            $this->addReplacement($identification, "[ID_{$this->idSeq}]");
        }

        if ($address !== null && trim($address) !== '') {
            $this->contactSeq++;
            $this->addReplacement($address, "[DIRECCION_{$this->contactSeq}]");
        }

        if ($emergencyPhone !== null && trim($emergencyPhone) !== '') {
            $this->contactSeq++;
            $this->addReplacement($emergencyPhone, "[TELEFONO_{$this->contactSeq}]");
        }

        return $token;
    }

    /**
     * Registers a guardian's identity fields and returns its neutral token.
     */
    public function addGuardian(
        string $givenNames,
        string $familyNames,
        ?string $document = null,
        ?string $phone = null,
        ?string $email = null,
    ): string {
        $this->guardianSeq++;
        $token = "[REPRESENTANTE_{$this->guardianSeq}]";
        $fullName = trim("{$givenNames} {$familyNames}");

        if ($fullName !== '') {
            $this->restorable[$token] = $fullName;
            $this->addReplacement($fullName, $token);
        }

        $this->addNameParts($givenNames, $token);
        $this->addNameParts($familyNames, $token);

        if ($document !== null && trim($document) !== '') {
            $this->idSeq++;
            $this->addReplacement($document, "[ID_{$this->idSeq}]");
        }

        if ($phone !== null && trim($phone) !== '') {
            $this->contactSeq++;
            $this->addReplacement($phone, "[TELEFONO_{$this->contactSeq}]");
        }

        if ($email !== null && trim($email) !== '') {
            $this->contactSeq++;
            $this->addReplacement($email, "[CORREO_{$this->contactSeq}]");
        }

        return $token;
    }

    /**
     * Ordered longest-first so full names replace before individual parts.
     *
     * @return list<array{needle: string, token: string}>
     */
    public function replacementsLongestFirst(): array
    {
        $sorted = $this->replacements;
        usort($sorted, fn (array $a, array $b) => mb_strlen($b['needle']) <=> mb_strlen($a['needle']));

        return $sorted;
    }

    /**
     * Only display-name tokens are restorable in memory; IDs, phones, emails
     * and generic masked PII are never restored.
     *
     * @return array<string, string>
     */
    public function restorableNames(): array
    {
        return $this->restorable;
    }

    private function addNameParts(string $value, string $token): void
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return;
        }

        $this->addReplacement($trimmed, $token);

        foreach (preg_split('/\s+/u', $trimmed) ?: [] as $part) {
            if (mb_strlen($part) >= 3) {
                $this->addReplacement($part, $token);
            }
        }
    }

    private function addReplacement(string $needle, string $token): void
    {
        $clean = trim($needle);

        if ($clean === '') {
            return;
        }

        $this->replacements[] = ['needle' => $clean, 'token' => $token];
    }
}
