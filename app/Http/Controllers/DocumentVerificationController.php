<?php

namespace App\Http\Controllers;

use AulaX\Documents\Application\VerifyDocument\VerifyDocumentQuery;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public, unauthenticated QR verification page (SPEC-012 DOC-R07.2 – R07.5).
 * Returns minimal public fields without PII or internal reasons, and the same
 * neutral not-found state whether the code does not exist or belongs to
 * another institution.
 */
class DocumentVerificationController extends Controller
{
    public function show(string $code, VerifyDocumentQuery $verify): Response
    {
        $result = $verify($code);

        return Inertia::render('Documents/Verify', [
            'document' => $result === null ? null : [
                'status' => $result->status,
                'statusLabel' => $result->statusLabel,
                'institutionName' => $result->institutionName,
                'institutionDeaCode' => $result->institutionDeaCode,
                'kind' => $result->kind,
                'kindLabel' => $result->kindLabel,
                'periodLabel' => $result->periodLabel,
                'issuedAt' => $result->issuedAt,
                'expiresAt' => $result->expiresAt,
                'voidedAt' => $result->voidedAt,
                'studentInitials' => $result->studentInitials,
                'studentIdLast4' => $result->studentIdLast4,
            ],
        ]);
    }
}
