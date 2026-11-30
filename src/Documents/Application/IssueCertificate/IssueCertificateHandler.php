<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\IssueCertificate;

use AulaX\Audit\Application\AuditTrail;
use AulaX\Documents\Application\DocumentAccess;
use AulaX\Documents\Application\DocumentAudit;
use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\DTO\CertificateData;
use AulaX\Documents\Application\DTO\DownloadablePdf;
use AulaX\Documents\Application\Port\AcademicFacts;
use AulaX\Documents\Application\Port\DocumentPermissions;
use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\Documents\Application\Port\InstitutionFacts;
use AulaX\Documents\Application\Port\PdfRenderer;
use AulaX\Documents\Application\Port\QrCodeGenerator;
use AulaX\Documents\Application\Port\StudentRecordFacts;
use AulaX\Documents\Application\ReportCardBuilder;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\GoodConductNote;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\ValidityPeriod;
use AulaX\Documents\Domain\VerificationCode;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;
use DateTimeImmutable;
use Throwable;

/**
 * Issues any of the five institution certificates in immutable PDF form with
 * a non-sequential QR verification code (SPEC-012 DOC-R04.1 – R04.6, R05,
 * R07.1, R08.2, R08.3, R09, R10).
 */
final readonly class IssueCertificateHandler
{
    private DocumentAccess $access;

    public function __construct(
        private IssuedDocumentRepository $documents,
        private DocumentStorage $storage,
        private PdfRenderer $renderer,
        private QrCodeGenerator $qr,
        private InstitutionFacts $institution,
        private AcademicFacts $academic,
        private StudentRecordFacts $students,
        private DocumentPermissions $permissions,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {
        $this->access = new DocumentAccess($permissions, $academic);
    }

    /**
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     * @throws DocumentNotFound
     */
    public function __invoke(IssueCertificateCommand $command): DownloadablePdf
    {
        $actorId = $this->access->ensureCanIssue();

        if (! $command->kind->isCertificate()) {
            throw BusinessRuleViolation::onField('kind', 'El tipo seleccionado no corresponde a una constancia.');
        }

        $validity = $command->kind->hasExpiration()
            ? ValidityPeriod::ofDays($command->validityDays)
            : null;

        $goodConductNote = $command->kind === DocumentKind::GoodConductCertificate
            ? GoodConductNote::fromNullable($command->goodConductNote)
            : null;

        $student = $this->students->student($command->studentId)
            ?? throw DocumentNotFound::create('Ese estudiante no existe.');
        $enrollments = $this->students->enrollmentsOf($command->studentId);

        $enrollment = $this->resolveEligibleEnrollment($command, $student, $enrollments);
        $this->access->ensureCanAccessGrade($actorId, $enrollment['gradeCode']);

        $yearName = $this->academic->schoolYearName($enrollment['schoolYearId'])
            ?? throw DocumentNotFound::create('Ese año escolar no existe.');

        $now = $this->clock->now();
        $expiresAt = $validity?->expiresAt($now);
        $header = $this->institution->header();
        $code = VerificationCode::generate();
        $verificationUrl = $this->institution->verificationUrlFor($code->normalized);
        $qrDataUri = $this->qr->toDataUri($verificationUrl);

        $certificateData = new CertificateData(
            header: $header,
            kind: $command->kind,
            studentFullName: $student['fullName'],
            studentIdentification: $student['identification'],
            schoolYearName: $yearName,
            gradeName: $enrollment['gradeName'],
            sectionLetter: $enrollment['sectionLetter'] !== '' ? $enrollment['sectionLetter'] : null,
            issuedAtDisplay: $now->format('d/m/Y'),
            expiresAtDisplay: $expiresAt?->format('d/m/Y'),
            verificationCodeFormatted: $code->formatted(),
            verificationUrl: $verificationUrl,
            qrDataUri: $qrDataUri,
            enrollmentDateDisplay: self::formatDate($enrollment['startsOn']),
            withdrawalDateDisplay: $student['latestWithdrawalDate'] !== null ? self::formatDate($student['latestWithdrawalDate']) : null,
            withdrawalReason: $student['latestWithdrawalReason'],
            goodConductNote: $goodConductNote?->value,
            progressionResultLabel: $enrollment['outcomeLabel'],
        );

        $pdfBytes = $this->renderer->renderCertificate($certificateData);
        $storedPath = $this->storage->store($pdfBytes);

        try {
            $documentId = $this->transactions->run(function () use ($command, $enrollment, $code, $storedPath, $pdfBytes, $student, $header, $yearName, $actorId, $now, $validity) {
                $document = IssuedDocument::issue(
                    studentId: $command->studentId,
                    schoolYearId: $enrollment['schoolYearId'],
                    sectionId: $enrollment['sectionId'],
                    gradeCode: $enrollment['gradeCode'],
                    kind: $command->kind,
                    term: null,
                    verificationCode: $code,
                    pdfPath: $storedPath,
                    pdfSha256: hash('sha256', $pdfBytes),
                    pdfBytes: strlen($pdfBytes),
                    studentFullNameSnapshot: $student['fullName'],
                    publicSummary: StudentPublicSummary::fromStudent($student['givenNames'], $student['familyNames'], $student['identification']),
                    institutionNameSnapshot: $header->name,
                    institutionDeaSnapshot: $header->deaCode,
                    periodLabel: $yearName,
                    issuedBy: $actorId,
                    issuedAt: $now,
                    validity: $validity,
                );

                $id = $this->documents->save($document);
                $this->audit->record(DocumentAudit::issued($id, $command->kind, $command->studentId, $yearName, $code->hint()));

                return $id;
            });
        } catch (Throwable $failure) {
            $this->storage->delete($storedPath);

            throw $failure;
        }

        return new DownloadablePdf(
            bytes: $pdfBytes,
            filename: ReportCardBuilder::slugFilename($command->kind->filePrefix(), $student['identification'], $yearName),
            documentId: $documentId->value,
        );
    }

    /**
     * @param  array{latestWithdrawalDate: ?string}  $student
     * @param  list<array{enrollmentId: int, schoolYearId: int, sectionId: int, gradeCode: string, gradeName: string, level: string, sectionLetter: string, startsOn: string, endsOn: ?string, endReason: ?string, isCurrent: bool, outcome: ?string, outcomeLabel: ?string, waitsToGraduate: bool, graduated: bool}>  $enrollments
     * @return array{enrollmentId: int, schoolYearId: int, sectionId: int, gradeCode: string, gradeName: string, level: string, sectionLetter: string, startsOn: string, endsOn: ?string, endReason: ?string, isCurrent: bool, outcome: ?string, outcomeLabel: ?string, waitsToGraduate: bool, graduated: bool}
     *
     * @throws BusinessRuleViolation
     */
    private function resolveEligibleEnrollment(IssueCertificateCommand $command, array $student, array $enrollments): array
    {
        return match ($command->kind) {
            DocumentKind::StudyCertificate => $this->forStudy($enrollments),
            DocumentKind::EnrollmentCertificate => $this->forEnrollment($enrollments, $command->schoolYearId),
            DocumentKind::WithdrawalCertificate => $this->forWithdrawal($student, $enrollments),
            DocumentKind::GoodConductCertificate => $this->forGoodConduct($enrollments, $command->schoolYearId),
            DocumentKind::ProgressionCertificate => $this->forProgression($enrollments, $command->schoolYearId, $command->graduationOnly),
            default => throw BusinessRuleViolation::onField('kind', 'El tipo seleccionado no corresponde a una constancia.'),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $enrollments
     * @return array<string, mixed>
     */
    private function forStudy(array $enrollments): array
    {
        $activeYearId = $this->academic->activeSchoolYearId();

        if ($activeYearId === null) {
            throw BusinessRuleViolation::onField('student', 'No hay un año escolar activo para emitir constancias de estudio.');
        }

        foreach (array_reverse($enrollments) as $enrollment) {
            if ($enrollment['schoolYearId'] === $activeYearId && $enrollment['isCurrent']) {
                return $enrollment;
            }
        }

        throw BusinessRuleViolation::onField('student', 'El estudiante no tiene una inscripción vigente en el año escolar activo.');
    }

    /**
     * @param  list<array<string, mixed>>  $enrollments
     * @return array<string, mixed>
     */
    private function forEnrollment(array $enrollments, ?int $schoolYearId): array
    {
        $targetYearId = $schoolYearId ?? $this->academic->activeSchoolYearId();

        if ($targetYearId === null) {
            throw BusinessRuleViolation::onField('school_year_id', 'Indica el año escolar de la constancia de inscripción.');
        }

        foreach (array_reverse($enrollments) as $enrollment) {
            if ($enrollment['schoolYearId'] === $targetYearId) {
                return $enrollment;
            }
        }

        throw BusinessRuleViolation::onField('student', 'El estudiante no tiene una inscripción válida en ese año escolar.');
    }

    /**
     * @param  array{latestWithdrawalDate: ?string}  $student
     * @param  list<array<string, mixed>>  $enrollments
     * @return array<string, mixed>
     */
    private function forWithdrawal(array $student, array $enrollments): array
    {
        if ($student['latestWithdrawalDate'] === null) {
            throw BusinessRuleViolation::onField('student', 'El estudiante no tiene un retiro registrado en este plantel.');
        }

        if ($enrollments === []) {
            throw BusinessRuleViolation::onField('student', 'El estudiante no tiene inscripciones válidas en este plantel.');
        }

        return $enrollments[array_key_last($enrollments)];
    }

    /**
     * @param  list<array<string, mixed>>  $enrollments
     * @return array<string, mixed>
     */
    private function forGoodConduct(array $enrollments, ?int $schoolYearId): array
    {
        if ($enrollments === []) {
            throw BusinessRuleViolation::onField('student', 'El estudiante no tiene inscripciones válidas en este plantel.');
        }

        if ($schoolYearId !== null) {
            foreach (array_reverse($enrollments) as $enrollment) {
                if ($enrollment['schoolYearId'] === $schoolYearId) {
                    return $enrollment;
                }
            }

            throw BusinessRuleViolation::onField('student', 'El estudiante no tiene una inscripción válida en ese año escolar.');
        }

        return $enrollments[array_key_last($enrollments)];
    }

    /**
     * @param  list<array<string, mixed>>  $enrollments
     * @return array<string, mixed>
     */
    private function forProgression(array $enrollments, ?int $schoolYearId, bool $graduationOnly): array
    {
        $candidates = $schoolYearId === null
            ? array_reverse($enrollments)
            : array_values(array_filter(array_reverse($enrollments), fn (array $item) => $item['schoolYearId'] === $schoolYearId));

        $found = null;

        foreach ($candidates as $enrollment) {
            if ($enrollment['outcome'] !== null) {
                $found = $enrollment;
                break;
            }
        }

        if ($found === null) {
            throw BusinessRuleViolation::onField('student', 'El estudiante no tiene un resultado de prosecución o egreso registrado para ese año escolar.');
        }

        if ($graduationOnly && $found['waitsToGraduate']) {
            throw BusinessRuleViolation::onField('student', 'El estudiante aún tiene materias pendientes por aprobar para egresar.');
        }

        if ($graduationOnly && ! $found['graduated']) {
            throw BusinessRuleViolation::onField('student', 'El estudiante no cuenta con condición de egresado en ese año escolar.');
        }

        return $found;
    }

    private static function formatDate(string $isoDate): string
    {
        return (new DateTimeImmutable($isoDate))->format('d/m/Y');
    }
}
