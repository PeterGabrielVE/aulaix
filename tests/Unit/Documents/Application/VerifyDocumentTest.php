<?php

use AulaX\Documents\Application\VerifyDocument\VerifyDocumentQuery;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\ValidityPeriod;
use AulaX\Documents\Domain\VerificationCode;
use AulaX\Documents\Domain\VoidReason;
use Tests\Fixtures\Documents\InMemoryIssuedDocumentRepository;
use Tests\Fixtures\Shared\FixedClock;

/**
 * SPEC-012 DOC-R07.2 – R07.5: public verification returns only allowed minimal
 * fields for valid, expired and voided documents and null for unknown/invalid
 * codes.
 */
it('returns minimal public verification data for valid, expired and voided documents and null for unknown codes', function () {
    $repo = new InMemoryIssuedDocumentRepository;
    $clock = new FixedClock(new DateTimeImmutable('2026-11-27 10:00:00'));
    $query = new VerifyDocumentQuery($repo, $clock);

    $code = VerificationCode::generate();
    $doc = IssuedDocument::issue(
        studentId: 5,
        schoolYearId: 1,
        sectionId: 10,
        gradeCode: 'media_1',
        kind: DocumentKind::GoodConductCertificate,
        term: null,
        verificationCode: $code,
        pdfPath: 'institutions/1/documents/'.str_repeat('a', 40).'.pdf',
        pdfSha256: str_repeat('b', 64),
        pdfBytes: 5000,
        studentFullNameSnapshot: 'Ana María Pérez Gómez',
        publicSummary: StudentPublicSummary::fromStudent('Ana María', 'Pérez Gómez', 'V30123456'),
        institutionNameSnapshot: 'Colegio Norte',
        institutionDeaSnapshot: 'S1234D',
        periodLabel: '2026-2027',
        issuedBy: 1,
        issuedAt: $clock->now,
        validity: ValidityPeriod::ofDays(30),
    );
    $id = $repo->save($doc);

    // 1) Valid document (works with hyphenated or lowercase input).
    $valid = $query(strtolower($code->formatted()));
    expect($valid)->not->toBeNull()
        ->and($valid->status)->toBe('valid')
        ->and($valid->institutionName)->toBe('Colegio Norte')
        ->and($valid->institutionDeaCode)->toBe('S1234D')
        ->and($valid->studentInitials)->toBe('A. M. P. G.')
        ->and($valid->studentIdLast4)->toBe('****3456')
        ->and(json_encode($valid))->not->toContain('Ana María')
        ->and(json_encode($valid))->not->toContain('30123456');

    // 2) Expired after 31 days.
    $clock->now = $clock->now->modify('+31 days');
    expect($query($code->normalized)->status)->toBe('expired');

    // 3) Voided overrides expired and never exposes internal void reason.
    $loaded = $repo->byId($id);
    $loaded->void(VoidReason::fromString('Motivo interno confidencial'), 1, $clock->now);
    $repo->save($loaded);

    $voided = $query($code->normalized);
    expect($voided->status)->toBe('voided')
        ->and($voided->voidedAt)->not->toBeNull()
        ->and(json_encode($voided))->not->toContain('Motivo interno confidencial');

    // 4) Unknown or malformed code returns null.
    expect($query('no-es-un-codigo'))->toBeNull()
        ->and($query(VerificationCode::generate()->normalized))->toBeNull();
});
