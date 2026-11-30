<?php

declare(strict_types=1);

namespace AulaX\Documents\Application;

use AulaX\Audit\Application\AuditEvent;
use AulaX\Audit\Application\AuditSubject;
use AulaX\Audit\Application\FieldChange;
use AulaX\Documents\Domain\DocumentId;
use AulaX\Documents\Domain\DocumentKind;
use AulaX\Documents\Domain\VoidReason;

/**
 * Audit log entries of SPEC-012 (DOC-R09.1, R09.2; S-07): records who issued
 * or voided each document (or batch), never PDF bytes, signature images or the
 * full verification code.
 */
final class DocumentAudit
{
    public static function issued(
        DocumentId $documentId,
        DocumentKind $kind,
        int $studentId,
        string $periodLabel,
        string $codeHint,
    ): AuditEvent {
        return AuditEvent::of('documents.document.issued', AuditSubject::of('issued_document', $documentId->value), [
            FieldChange::of('kind', null, $kind->value),
            FieldChange::of('student_id', null, $studentId),
            FieldChange::of('period', null, $periodLabel),
            FieldChange::of('code_hint', null, $codeHint),
        ]);
    }

    public static function batchIssued(
        int $sectionId,
        DocumentKind $kind,
        string $periodLabel,
        int $count,
    ): AuditEvent {
        return AuditEvent::of('documents.batch.issued', AuditSubject::of('section', $sectionId), [
            FieldChange::of('kind', null, $kind->value),
            FieldChange::of('period', null, $periodLabel),
            FieldChange::of('count', null, $count),
        ]);
    }

    public static function voided(DocumentId $documentId, VoidReason $reason): AuditEvent
    {
        return AuditEvent::of('documents.document.voided', AuditSubject::of('issued_document', $documentId->value), [
            FieldChange::of('status', 'valid', 'voided'),
            FieldChange::of('reason', null, $reason->value),
        ]);
    }
}
