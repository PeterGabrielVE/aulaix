<?php

use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\ValidityPeriod;
use AulaX\Documents\Domain\VerificationCode;
use AulaX\Tenancy\Application\TenantActivator;
use AulaX\Tenancy\Application\TenantContext;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionMapper;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-012 DOC-R07.4, R07.5, R10.1 – R10.3 (ADR 0015): real two-institution
 * isolation against committed PostgreSQL rows (runs under both direct Postgres
 * and PgBouncer `--group=rls`).
 */
test('isolates documents across institutions and enforces read-only verification on inactive institutions', function () {
    $north = Institution::factory()->create(['subdomain' => 'doc-iso-norte', 'name' => 'Colegio Norte']);
    $south = Institution::factory()->create(['subdomain' => 'doc-iso-sur', 'name' => 'Colegio Sur']);
    $northCtx = TenantContext::of(InstitutionMapper::toDomain($north));
    $southCtx = TenantContext::of(InstitutionMapper::toDomain($south));

    $actorId = DB::table('users')->insertGetId([
        'name' => 'Admin Iso', 'email' => 'admin-doc-iso@example.com', 'password' => bcrypt('secret'), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $code = VerificationCode::generate();
    $activator = app(TenantActivator::class);
    $repo = app(IssuedDocumentRepository::class);

    $docId = $activator->within($northCtx, function () use ($repo, $actorId, $north, $code) {
        $studentId = DB::table('students')->insertGetId([
            'given_names' => 'Ana', 'family_names' => 'Norte', 'sex' => 'female', 'birth_date' => '2013-01-01',
            'nationality' => 'V', 'identification_type' => 'national_id', 'identification' => 'V31000111', 'status' => 'active',
        ]);

        return $repo->save(IssuedDocument::issue(
            studentId: $studentId,
            schoolYearId: null,
            sectionId: null,
            gradeCode: 'media_1',
            kind: DocumentKind::StudyCertificate,
            term: null,
            verificationCode: $code,
            pdfPath: "institutions/{$north->id}/documents/".str_repeat('a', 40).'.pdf',
            pdfSha256: str_repeat('b', 64),
            pdfBytes: 2048,
            studentFullNameSnapshot: 'Ana Norte',
            publicSummary: StudentPublicSummary::fromStudent('Ana', 'Norte', 'V31000111'),
            institutionNameSnapshot: 'Colegio Norte',
            institutionDeaSnapshot: 'S1111D',
            periodLabel: '2026-2027',
            issuedBy: $actorId,
            issuedAt: new DateTimeImmutable('2026-11-27 10:00:00'),
            validity: ValidityPeriod::ofDays(90),
        ));
    });

    // South cannot see North's document via RLS nor via HTTP public QR verification.
    $southLookup = $activator->within($southCtx, fn () => $repo->byId($docId));
    expect($southLookup)->toBeNull();

    $this->get(tenantUrl($south, "/verificar/{$code->normalized}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Documents/Verify')->where('document', null));

    // Deactivating North keeps public QR verification working in read-only mode while blocking normal routes.
    DB::table('institutions')->where('id', $north->id)->update(['status' => 'inactive']);

    $this->get(tenantUrl($north, "/verificar/{$code->normalized}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Documents/Verify')
            ->where('document.status', 'valid')
            ->where('document.institutionName', 'Colegio Norte')
            ->where('document.studentInitials', 'A. N.')
        );

    $this->get(tenantUrl($north, '/documentos'))->assertNotFound();
});
