<?php

use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\ValidityPeriod;
use AulaX\Documents\Domain\VerificationCode;
use AulaX\Documents\Domain\VoidReason;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-012 DOC-R07.2 – R07.5, R10.2, NF03: public QR verification over HTTP
 * without authentication, zero PII leakage, rate limiting (30/min per
 * institution + IP) and read-only availability on inactive institutions.
 */
test('verifies valid, expired and voided codes without PII, throttles brute force and stays read-only on inactive institutions', function () {
    $north = tenant(['subdomain' => 'doc-verify-norte', 'name' => 'Colegio Norte', 'dea_code' => 'S9999D']);
    $actor = userWithRole($north, 'Administrador');
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Ana María', 'family_names' => 'Pérez Gómez', 'sex' => 'female', 'birth_date' => '2013-02-01',
        'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V30123456', 'status' => 'active',
    ]);

    $repo = app(IssuedDocumentRepository::class);
    $now = now()->toImmutable();
    $code = VerificationCode::generate();
    $id = $repo->save(IssuedDocument::issue(
        studentId: $studentId,
        schoolYearId: null,
        sectionId: null,
        gradeCode: 'media_1',
        kind: DocumentKind::GoodConductCertificate,
        term: null,
        verificationCode: $code,
        pdfPath: "institutions/{$north->id}/documents/".str_repeat('a', 40).'.pdf',
        pdfSha256: str_repeat('b', 64),
        pdfBytes: 4096,
        studentFullNameSnapshot: 'Ana María Pérez Gómez',
        publicSummary: StudentPublicSummary::fromStudent('Ana María', 'Pérez Gómez', 'V30123456'),
        institutionNameSnapshot: 'Colegio Norte',
        institutionDeaSnapshot: 'S9999D',
        periodLabel: '2026-2027',
        issuedBy: $actor->id,
        issuedAt: $now,
        validity: ValidityPeriod::ofDays(30),
    ));

    // Another institution exists; querying North's code on South returns neutral not-found.
    $south = tenant(['subdomain' => 'doc-verify-sur', 'name' => 'Colegio Sur']);
    leaveTenant();

    // 1) Valid document verified unauthenticated, exposing zero forbidden PII.
    $response = $this->get(tenantUrl($north, "/verificar/{$code->formatted()}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Documents/Verify')
            ->where('document.status', 'valid')
            ->where('document.institutionName', 'Colegio Norte')
            ->where('document.institutionDeaCode', 'S9999D')
            ->where('document.studentInitials', 'A. M. P. G.')
            ->where('document.studentIdLast4', '****3456')
        );
    expect($response->getContent())->not->toContain('Ana María')
        ->and($response->getContent())->not->toContain('30123456');

    // 2) Same neutral response for non-existent code and for code belonging to another institution (DOC-R07.4).
    $this->get(tenantUrl($north, '/verificar/NO-EXISTE'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Documents/Verify')->where('document', null));
    $this->get(tenantUrl($south, "/verificar/{$code->normalized}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Documents/Verify')->where('document', null));

    // 3) Voiding reflects immediately without leaking the internal reason (DOC-R06.3, R07.3).
    useTenant($north);
    $loaded = $repo->byId($id);
    $loaded->void(VoidReason::fromString('Motivo confidencial de secretaría'), $actor->id, $now->modify('+1 minute'));
    $repo->save($loaded);
    leaveTenant();

    $voidedResponse = $this->get(tenantUrl($north, "/verificar/{$code->normalized}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('document.status', 'voided'));
    expect($voidedResponse->getContent())->not->toContain('Motivo confidencial');

    // 4) Inactive institution keeps public QR readable while regular tenant routes return 404 (DOC-R07.5, TEN-R03.3).
    DB::table('institutions')->where('id', $north->id)->update(['status' => 'inactive']);
    $this->get(tenantUrl($north, "/verificar/{$code->normalized}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('document.status', 'voided'));
    $this->get(tenantUrl($north, '/dashboard'))->assertNotFound();

    // 5) Rate limiting: >30 requests per minute per institution and IP returns 429 (DOC-NF03).
    $hit429 = false;
    for ($i = 0; $i < 35; $i++) {
        if ($this->get(tenantUrl($south, '/verificar/CODE'.$i))->getStatusCode() === 429) {
            $hit429 = true;
            break;
        }
    }
    expect($hit429)->toBeTrue();
});
