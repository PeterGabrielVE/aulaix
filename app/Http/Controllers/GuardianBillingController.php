<?php

namespace App\Http\Controllers;

use AulaX\Billing\Application\Payments\ReportGuardianPaymentCommand;
use AulaX\Billing\Application\Payments\ReportGuardianPaymentHandler;
use AulaX\Billing\Application\Portal\ShowGuardianStudentBillingQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Guardian Portal billing adapter (/mis-representados/{student}/pagos, SPEC-022 PAG-R05).
 */
class GuardianBillingController extends Controller
{
    public function show(Request $request, int $student, ShowGuardianStudentBillingQuery $query): InertiaResponse
    {
        $yearId = $request->filled('year') ? (int) $request->query('year') : null;
        $view = $query((int) $request->user()->id, $student, $yearId);

        return Inertia::render('Billing/GuardianAccount', [
            'account' => [
                'selectedYearId' => $view->selectedYearId,
                'schoolYears' => $view->schoolYears,
                'student' => $view->student,
                'settings' => $view->settings,
                'totals' => $view->totals,
                'charges' => $view->charges,
                'payments' => $view->payments,
                'discounts' => $view->discounts,
            ],
        ]);
    }

    public function report(Request $request, int $student, ReportGuardianPaymentHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['efectivo_usd', 'efectivo_ves', 'transferencia', 'pago_movil', 'zelle', 'punto_venta', 'otro'])],
            'currency' => ['required', Rule::in(['USD', 'VES'])],
            'amount' => ['required', 'string', 'max:24'],
            'exchange_rate' => ['nullable', 'string', 'max:24'],
            'reference' => ['nullable', 'string', 'max:120'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.charge_id' => ['required', 'integer', 'min:1'],
            'allocations.*.amount_usd' => ['nullable', 'string', 'max:24'],
            'evidence' => ['nullable', 'file', 'max:5120'],
        ]);

        $allocations = array_map(fn (array $a) => [
            'chargeId' => (int) $a['charge_id'],
            'amountUsd' => $a['amount_usd'] ?? null,
        ], $data['allocations']);

        $rawEvidence = $request->hasFile('evidence')
            ? (string) file_get_contents((string) $request->file('evidence')->getRealPath())
            : null;

        $handler(new ReportGuardianPaymentCommand(
            guardianAccountId: (int) $request->user()->id,
            studentId: $student,
            method: (string) $data['method'],
            currency: (string) $data['currency'],
            amountDecimal: (string) $data['amount'],
            exchangeRateDecimal: $data['exchange_rate'] ?? null,
            reference: $data['reference'] ?? null,
            paidOn: (string) $data['paid_on'],
            notes: $data['notes'] ?? null,
            allocations: $allocations,
            evidenceRawBytes: $rawEvidence,
        ));

        return back()->with('status', 'Pago reportado. Quedó pendiente de verificación por la administración.');
    }
}
