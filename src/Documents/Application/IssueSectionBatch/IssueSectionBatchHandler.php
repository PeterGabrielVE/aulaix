<?php

declare(strict_types=1);

namespace AulaX\Documents\Application\IssueSectionBatch;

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
 * Issues all report cards of a section in one consolidated downloadable PDF,
 * while registering each student's report card individually with its own
 * immutable PDF and unique QR verification code (SPEC-012 DOC-R03.1 – R03.4,
 * R05, R07.1, R08.2, R08.3, R09, R10).
 */
final readonly class IssueSectionBatchHandler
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
    public function __invoke(IssueSectionBatchCommand $command): DownloadablePdf
    {
        $actorId = $this->access->ensureCanIssue();

        if ($command->term !== null && ($command->term < 1 || $command->term > 3)) {
            throw BusinessRuleViolation::onField('term', 'El lapso debe ser 1, 2 o 3.');
        }

        $section = $this->academic->section($command->schoolYearId, $command->sectionId)
            ?? throw DocumentNotFound::create('Esa sección no existe.');
        $this->access->ensureCanAccessGrade($actorId, $section['gradeCode']);

        $yearName = $this->academic->schoolYearName($command->schoolYearId)
            ?? throw DocumentNotFound::create('Ese año escolar no existe.');

        $requiredTerm = $command->term ?? 3;

        if ($this->academic->termStatus($command->schoolYearId, $requiredTerm) !== 'closed') {
            $message = $command->term === null
                ? 'La boleta final solo se emite cuando el tercer lapso está cerrado.'
                : 'Solo se pueden emitir boletas de lapsos cerrados.';

            throw BusinessRuleViolation::onField('term', $message);
        }

        $termEndDate = $this->academic->termEndDate($command->schoolYearId, $requiredTerm);
        $eligible = $this->students->eligibleSectionStudents($command->schoolYearId, $command->sectionId, $termEndDate);

        if ($eligible === []) {
            throw BusinessRuleViolation::onField('section', 'La sección no tiene estudiantes elegibles para emitir boletas en este período.');
        }

        $studentIds = array_map(fn (array $row) => $row['studentId'], $eligible);
        $snapshots = $this->evaluation->reportCards($command->schoolYearId, $command->sectionId, $studentIds, $command->term);
        $attendanceSummaries = $this->attendance?->summariesForStudents($command->schoolYearId, $studentIds) ?? [];

        // Reuse the header (inline logo + signatures) once across the whole batch (design Risk 1).
        $header = $this->institution->header();
        $now = $this->clock->now();
        $kind = $command->term === null ? DocumentKind::FinalReport : DocumentKind::TermReport;
        $periodLabel = ReportCardBuilder::periodLabel($yearName, $command->term);

        $cards = [];
        $preparedDocuments = [];
        $storedPaths = [];

        try {
            foreach ($eligible as $student) {
                $snapshot = $snapshots[$student['studentId']] ?? [
                    'level' => $section['level'],
                    'subjects' => [],
                    'pendings' => [],
                    'primaryMarks' => [],
                    'initialReports' => [],
                ];

                $code = VerificationCode::generate();
                $verificationUrl = $this->institution->verificationUrlFor($code->normalized);
                $qrDataUri = $this->qr->toDataUri($verificationUrl);

                $card = ReportCardBuilder::build(
                    header: $header,
                    schoolYearName: $yearName,
                    section: $section,
                    student: $student,
                    snapshot: $snapshot,
                    term: $command->term,
                    progressionLabel: $student['outcomeLabel'],
                    issuedAt: $now,
                    code: $code,
                    verificationUrl: $verificationUrl,
                    qrDataUri: $qrDataUri,
                    attendanceSummary: $attendanceSummaries[$student['studentId']] ?? null,
                );

                $individualBytes = $this->renderer->renderReportCard($card);
                $path = $this->storage->store($individualBytes);
                $storedPaths[] = $path;
                $cards[] = $card;

                $preparedDocuments[] = IssuedDocument::issue(
                    studentId: $student['studentId'],
                    schoolYearId: $command->schoolYearId,
                    sectionId: $command->sectionId,
                    gradeCode: $section['gradeCode'],
                    kind: $kind,
                    term: $command->term,
                    verificationCode: $code,
                    pdfPath: $path,
                    pdfSha256: hash('sha256', $individualBytes),
                    pdfBytes: strlen($individualBytes),
                    studentFullNameSnapshot: $student['fullName'],
                    publicSummary: StudentPublicSummary::fromStudent($student['givenNames'], $student['familyNames'], $student['identification']),
                    institutionNameSnapshot: $header->name,
                    institutionDeaSnapshot: $header->deaCode,
                    periodLabel: $periodLabel,
                    issuedBy: $actorId,
                    issuedAt: $now,
                );
            }

            $batchPdfBytes = $this->renderer->renderBatchReportCards($cards);

            $this->transactions->run(function () use ($preparedDocuments, $command, $kind, $periodLabel) {
                foreach ($preparedDocuments as $document) {
                    $this->documents->save($document);
                }

                $this->audit->record(DocumentAudit::batchIssued($command->sectionId, $kind, $periodLabel, count($preparedDocuments)));

                foreach ($preparedDocuments as $document) {
                    $this->issuedHooks->notify($document->studentId, $command->schoolYearId, $command->term, $periodLabel);
                }
            });
        } catch (Throwable $failure) {
            foreach ($storedPaths as $path) {
                $this->storage->delete($path);
            }

            throw $failure;
        }

        $suffix = $command->term === null ? 'final' : "l{$command->term}";

        return new DownloadablePdf(
            bytes: $batchPdfBytes,
            filename: ReportCardBuilder::slugFilename('boletas-lote', "{$section['gradeCode']}-{$section['letter']}", $suffix),
            documentId: null,
            documentCount: count($preparedDocuments),
        );
    }
}
