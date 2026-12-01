<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\IssueTermReport;

use AulaX\Audit\Application\AuditTrail;
use AulaX\Documents\Application\DocumentAccess;
use AulaX\Documents\Application\DocumentAudit;
use AulaX\Documents\Application\DocumentNotFound;
use AulaX\Documents\Application\DTO\DownloadablePdf;
use AulaX\Documents\Application\Port\AcademicFacts;
use AulaX\Documents\Application\Port\AttendanceFacts;
use AulaX\Documents\Application\Port\DocumentPermissions;
use AulaX\Documents\Application\Port\DocumentStorage;
use AulaX\Documents\Application\Port\EvaluationFacts;
use AulaX\Documents\Application\Port\InstitutionFacts;
use AulaX\Documents\Application\Port\PdfRenderer;
use AulaX\Documents\Application\Port\QrCodeGenerator;
use AulaX\Documents\Application\Port\StudentRecordFacts;
use AulaX\Documents\Application\ReportCardBuilder;
use AulaX\Documents\Application\ReportCardIssuedHooks;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\IssuedDocument;
use AulaX\Documents\Domain\IssuedDocumentRepository;
use AulaX\Documents\Domain\StudentPublicSummary;
use AulaX\Documents\Domain\VerificationCode;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\Clock;
use Throwable;

/**
 * Issues an immutable term report card PDF for a student in a closed term
 * across Inicial, Primaria and Media General (SPEC-012 DOC-R01.1 – R01.6,
 * R05, R07.1, R08.2, R08.3, R09, R10).
 */
final readonly class IssueTermReportHandler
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
        private EvaluationFacts $evaluation,
        private DocumentPermissions $permissions,
        private AuditTrail $audit,
        private TransactionManager $transactions,
        private Clock $clock,
        private ?AttendanceFacts $attendance = null,
        private ReportCardIssuedHooks $issuedHooks = new ReportCardIssuedHooks([]),
    ) {
        $this->access = new DocumentAccess($permissions, $academic);
    }

    /**
     * @throws AuthorizationDenied
     * @throws BusinessRuleViolation
     * @throws DocumentNotFound
     */
    public function __invoke(IssueTermReportCommand $command): DownloadablePdf
    {
        $actorId = $this->access->ensureCanIssue();

        if ($command->term < 1 || $command->term > 3) {
            throw BusinessRuleViolation::onField('term', 'El lapso debe ser 1, 2 o 3.');
        }

        $section = $this->academic->section($command->schoolYearId, $command->sectionId)
            ?? throw DocumentNotFound::create('Esa sección no existe.');
        $this->access->ensureCanAccessGrade($actorId, $section['gradeCode']);

        $yearName = $this->academic->schoolYearName($command->schoolYearId)
            ?? throw DocumentNotFound::create('Ese año escolar no existe.');
        $termStatus = $this->academic->termStatus($command->schoolYearId, $command->term);

        if ($termStatus !== 'closed') {
            throw BusinessRuleViolation::onField('term', 'Solo se pueden emitir boletas de lapsos cerrados.');
        }

        $student = $this->students->student($command->studentId)
            ?? throw DocumentNotFound::create('Ese estudiante no existe.');
        $termEndDate = $this->academic->termEndDate($command->schoolYearId, $command->term);
        $enrollment = null;

        foreach ($this->students->enrollmentsOf($command->studentId) as $candidate) {
            if (ReportCardBuilder::isEnrollmentEligibleForTerm($candidate, $command->schoolYearId, $command->sectionId, $termEndDate)) {
                $enrollment = $candidate;
            }
        }

        if ($enrollment === null) {
            throw BusinessRuleViolation::onField('student', 'El estudiante no tiene una inscripción válida en esa sección para ese lapso.');
        }

        $snapshot = $this->evaluation->reportCards($command->schoolYearId, $command->sectionId, [$command->studentId], $command->term)[$command->studentId] ?? [
            'level' => $section['level'],
            'subjects' => [],
            'pendings' => [],
            'primaryMarks' => [],
            'initialReports' => [],
        ];

        $now = $this->clock->now();
        $header = $this->institution->header();
        $code = VerificationCode::generate();
        $verificationUrl = $this->institution->verificationUrlFor($code->normalized);
        $qrDataUri = $this->qr->toDataUri($verificationUrl);

        $attendanceSummary = $this->attendance?->summariesForStudents($command->schoolYearId, [$command->studentId])[$command->studentId] ?? null;

        $card = ReportCardBuilder::build(
            header: $header,
            schoolYearName: $yearName,
            section: $section,
            student: $student,
            snapshot: $snapshot,
            term: $command->term,
            progressionLabel: null,
            issuedAt: $now,
            code: $code,
            verificationUrl: $verificationUrl,
            qrDataUri: $qrDataUri,
            attendanceSummary: $attendanceSummary,
        );

        $pdfBytes = $this->renderer->renderReportCard($card);
        $storedPath = $this->storage->store($pdfBytes);

        try {
            $documentId = $this->transactions->run(function () use ($command, $section, $code, $storedPath, $pdfBytes, $student, $header, $card, $actorId, $now) {
                $document = IssuedDocument::issue(
                    studentId: $command->studentId,
                    schoolYearId: $command->schoolYearId,
                    sectionId: $command->sectionId,
                    gradeCode: $section['gradeCode'],
                    kind: DocumentKind::TermReport,
                    term: $command->term,
                    verificationCode: $code,
                    pdfPath: $storedPath,
                    pdfSha256: hash('sha256', $pdfBytes),
                    pdfBytes: strlen($pdfBytes),
                    studentFullNameSnapshot: $student['fullName'],
                    publicSummary: StudentPublicSummary::fromStudent($student['givenNames'], $student['familyNames'], $student['identification']),
                    institutionNameSnapshot: $header->name,
                    institutionDeaSnapshot: $header->deaCode,
                    periodLabel: $card->periodLabel,
                    issuedBy: $actorId,
                    issuedAt: $now,
                );

                $id = $this->documents->save($document);
                $this->audit->record(DocumentAudit::issued($id, DocumentKind::TermReport, $command->studentId, $card->periodLabel, $code->hint()));
                $this->issuedHooks->notify($command->studentId, $command->schoolYearId, $command->term, $card->periodLabel);

                return $id;
            });
        } catch (Throwable $failure) {
            $this->storage->delete($storedPath);

            throw $failure;
        }

        return new DownloadablePdf(
            bytes: $pdfBytes,
            filename: ReportCardBuilder::slugFilename(DocumentKind::TermReport->filePrefix(), $student['identification'], "l{$command->term}"),
            documentId: $documentId->value,
        );
    }
}
