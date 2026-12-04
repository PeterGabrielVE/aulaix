<?php

namespace App\Http\Controllers;

use AulaX\Billing\Application\Charges\GenerateChargesCommand;
use AulaX\Billing\Application\Charges\GenerateChargesHandler;
use AulaX\Billing\Application\Charges\VoidChargeCommand;
use AulaX\Billing\Application\Charges\VoidChargeHandler;
use AulaX\Billing\Application\Concepts\CreateFeeConceptCommand;
use AulaX\Billing\Application\Concepts\CreateFeeConceptHandler;
use AulaX\Billing\Application\Concepts\ToggleFeeConceptCommand;
use AulaX\Billing\Application\Concepts\ToggleFeeConceptHandler;
use AulaX\Billing\Application\Concepts\UpdateFeeConceptCommand;
use AulaX\Billing\Application\Concepts\UpdateFeeConceptHandler;
use AulaX\Billing\Application\Dashboard\SendPaymentRemindersCommand;
use AulaX\Billing\Application\Dashboard\SendPaymentRemindersHandler;
use AulaX\Billing\Application\Dashboard\ShowBillingDashboardQuery;
use AulaX\Billing\Application\Dashboard\ShowStudentAccountQuery;
use AulaX\Billing\Application\Discounts\RevokeStudentDiscountCommand;
use AulaX\Billing\Application\Discounts\RevokeStudentDiscountHandler;
use AulaX\Billing\Application\Discounts\UpsertStudentDiscountCommand;
use AulaX\Billing\Application\Discounts\UpsertStudentDiscountHandler;
use AulaX\Billing\Application\Payments\ApprovePaymentCommand;
use AulaX\Billing\Application\Payments\ApprovePaymentHandler;
use AulaX\Billing\Application\Payments\DownloadEvidenceQuery;
use AulaX\Billing\Application\Payments\DownloadReceiptQuery;
use AulaX\Billing\Application\Payments\RecordDirectPaymentCommand;
use AulaX\Billing\Application\Payments\RecordDirectPaymentHandler;
use AulaX\Billing\Application\Payments\RejectPaymentCommand;
use AulaX\Billing\Application\Payments\RejectPaymentHandler;
use AulaX\Billing\Application\Payments\VoidPaymentCommand;
use AulaX\Billing\Application\Payments\VoidPaymentHandler;
use AulaX\Billing\Application\Settings\UpdateBillingSettingsCommand;
use AulaX\Billing\Application\Settings\UpdateBillingSettingsHandler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * «Pagos» administrative adapter (SPEC-022 PAG-R01 – R08, ADR 0019).
 * Delegates all business logic to Billing\Application use cases.
 */
class BillingController extends Controller
{
    public function index(Request $request, ShowBillingDashboardQuery $query): InertiaResponse
    {
        $yearId = $request->filled('year') ? (int) $request->query('year') : null;
        $status = (string) $request->query('status', 'all');
        $grade = (string) $request->query('grade', '');
        $search = (string) $request->query('search', '');

        $view = $query((int) $request->user()->id, $yearId, $status, $grade, $search);

        return Inertia::render('Billing/Index', [
            'dashboard' => [
                'canManage' => $view->canManage,
                'selectedYearId' => $view->selectedYearId,
                'schoolYears' => $view->schoolYears,
                'settings' => $view->settings,
                'summary' => $view->summary,
                'concepts' => $view->concepts,
                'students' => $view->students,
                'pendingPayments' => $view->pendingPayments,
                'filters' => $view->filters,
            ],
        ]);
    }

    public function student(Request $request, int $student, ShowStudentAccountQuery $query): InertiaResponse
    {
        $yearId = $request->filled('year') ? (int) $request->query('year') : null;
        $view = $query((int) $request->user()->id, $student, $yearId);

        return Inertia::render('Billing/StudentAccount', [
            'account' => [
                'canManage' => $view->canManage,
                'selectedYearId' => $view->selectedYearId,
                'schoolYears' => $view->schoolYears,
                'student' => $view->student,
                'settings' => $view->settings,
                'totals' => $view->totals,
                'charges' => $view->charges,
                'payments' => $view->payments,
                'discounts' => $view->discounts,
                'concepts' => $view->concepts,
            ],
        ]);
    }

    public function updateSettings(Request $request, UpdateBillingSettingsHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'exchange_rate' => ['nullable', 'string', 'max:32'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        $handler(new UpdateBillingSettingsCommand(
            actorId: (int) $request->user()->id,
            exchangeRateDecimal: $data['exchange_rate'] ?? null,
            paymentInstructions: $data['payment_instructions'] ?? null,
        ));

        return back()->with('status', 'Configuración de cobranza actualizada.');
    }

    public function storeConcept(Request $request, CreateFeeConceptHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'school_year_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['inscripcion', 'mensualidad', 'otro'])],
            'amount_usd' => ['required', 'string', 'max:24'],
            'scope_type' => ['nullable', Rule::in(['all', 'levels', 'grades'])],
            'scope_values' => ['nullable', 'array'],
            'scope_values.*' => ['string', 'max:40'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:28'],
        ]);

        $handler(new CreateFeeConceptCommand(
            actorId: (int) $request->user()->id,
            schoolYearId: (int) $data['school_year_id'],
            name: (string) $data['name'],
            type: (string) $data['type'],
            amountUsdDecimal: (string) $data['amount_usd'],
            scopeType: (string) ($data['scope_type'] ?? 'all'),
            scopeValues: array_values($data['scope_values'] ?? []),
            dueDay: isset($data['due_day']) ? (int) $data['due_day'] : null,
        ));

        return back()->with('status', 'Concepto de cobro creado.');
    }

    public function updateConcept(Request $request, int $concept, UpdateFeeConceptHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['inscripcion', 'mensualidad', 'otro'])],
            'amount_usd' => ['required', 'string', 'max:24'],
            'scope_type' => ['nullable', Rule::in(['all', 'levels', 'grades'])],
            'scope_values' => ['nullable', 'array'],
            'scope_values.*' => ['string', 'max:40'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:28'],
        ]);

        $handler(new UpdateFeeConceptCommand(
            actorId: (int) $request->user()->id,
            conceptId: $concept,
            name: (string) $data['name'],
            type: (string) $data['type'],
            amountUsdDecimal: (string) $data['amount_usd'],
            scopeType: (string) ($data['scope_type'] ?? 'all'),
            scopeValues: array_values($data['scope_values'] ?? []),
            dueDay: isset($data['due_day']) ? (int) $data['due_day'] : null,
        ));

        return back()->with('status', 'Concepto de cobro actualizado.');
    }

    public function toggleConcept(Request $request, int $concept, ToggleFeeConceptHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $handler(new ToggleFeeConceptCommand(
            actorId: (int) $request->user()->id,
            conceptId: $concept,
            active: (bool) $data['active'],
        ));

        return back()->with('status', $data['active'] ? 'Concepto reactivado.' : 'Concepto desactivado.');
    }

    public function storeDiscount(Request $request, UpsertStudentDiscountHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'school_year_id' => ['required', 'integer', 'min:1'],
            'student_id' => ['required', 'integer', 'min:1'],
            'concept_id' => ['nullable', 'integer', 'min:1'],
            'discount_type' => ['required', Rule::in(['percentage', 'fixed_usd'])],
            'value' => ['required', 'string', 'max:24'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $handler(new UpsertStudentDiscountCommand(
            actorId: (int) $request->user()->id,
            schoolYearId: (int) $data['school_year_id'],
            studentId: (int) $data['student_id'],
            conceptId: isset($data['concept_id']) ? (int) $data['concept_id'] : null,
            discountType: (string) $data['discount_type'],
            valueInput: (string) $data['value'],
            reason: (string) $data['reason'],
        ));

        return back()->with('status', 'Beca o descuento registrado.');
    }

    public function destroyDiscount(Request $request, int $discount, RevokeStudentDiscountHandler $handler): RedirectResponse
    {
        $handler(new RevokeStudentDiscountCommand(
            actorId: (int) $request->user()->id,
            discountId: $discount,
        ));

        return back()->with('status', 'Beca o descuento revocado.');
    }

    public function generateCharges(Request $request, GenerateChargesHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'concept_id' => ['required', 'integer', 'min:1'],
            'period_key' => ['required', 'string', 'max:40'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'student_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:160'],
        ]);

        $result = $handler(new GenerateChargesCommand(
            actorId: (int) $request->user()->id,
            conceptId: (int) $data['concept_id'],
            periodKey: (string) $data['period_key'],
            dueDate: (string) $data['due_date'],
            studentId: isset($data['student_id']) ? (int) $data['student_id'] : null,
            descriptionOverride: $data['description'] ?? null,
        ));

        return back()->with(
            'status',
            "Cargos emitidos: {$result->created} (exonerados: {$result->waived}, duplicados omitidos: {$result->skippedDuplicates}).",
        );
    }

    public function voidCharge(Request $request, int $charge, VoidChargeHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $handler(new VoidChargeCommand(
            actorId: (int) $request->user()->id,
            chargeId: $charge,
            reason: (string) $data['reason'],
        ));

        return back()->with('status', 'Cargo anulado correctamente.');
    }

    public function storePayment(Request $request, RecordDirectPaymentHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'min:1'],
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
        ]);

        $allocations = array_map(fn (array $a) => [
            'chargeId' => (int) $a['charge_id'],
            'amountUsd' => $a['amount_usd'] ?? null,
        ], $data['allocations']);

        $handler(new RecordDirectPaymentCommand(
            actorId: (int) $request->user()->id,
            studentId: (int) $data['student_id'],
            method: (string) $data['method'],
            currency: (string) $data['currency'],
            amountDecimal: (string) $data['amount'],
            exchangeRateDecimal: $data['exchange_rate'] ?? null,
            reference: $data['reference'] ?? null,
            paidOn: (string) $data['paid_on'],
            notes: $data['notes'] ?? null,
            allocations: $allocations,
        ));

        return back()->with('status', 'Pago registrado y recibo interno emitido.');
    }

    public function approvePayment(Request $request, int $payment, ApprovePaymentHandler $handler): RedirectResponse
    {
        $handler(new ApprovePaymentCommand(
            actorId: (int) $request->user()->id,
            paymentId: $payment,
        ));

        return back()->with('status', 'Pago aprobado y recibo interno emitido.');
    }

    public function rejectPayment(Request $request, int $payment, RejectPaymentHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $handler(new RejectPaymentCommand(
            actorId: (int) $request->user()->id,
            paymentId: $payment,
            reason: (string) $data['reason'],
        ));

        return back()->with('status', 'Pago reportado rechazado.');
    }

    public function voidPayment(Request $request, int $payment, VoidPaymentHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $handler(new VoidPaymentCommand(
            actorId: (int) $request->user()->id,
            paymentId: $payment,
            reason: (string) $data['reason'],
        ));

        return back()->with('status', 'Pago anulado y saldos revertidos.');
    }

    public function sendReminders(Request $request, SendPaymentRemindersHandler $handler): RedirectResponse
    {
        $data = $request->validate([
            'school_year_id' => ['required', 'integer', 'min:1'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'min:1'],
        ]);

        $result = $handler(new SendPaymentRemindersCommand(
            actorId: (int) $request->user()->id,
            schoolYearId: (int) $data['school_year_id'],
            studentIds: isset($data['student_ids']) ? array_map('intval', $data['student_ids']) : null,
        ));

        return back()->with(
            'status',
            "Recordatorios enviados: {$result->studentsNotified} (omitidos por enfriamiento 24 h: {$result->skippedCooldown}).",
        );
    }

    public function downloadReceipt(Request $request, int $payment, DownloadReceiptQuery $query): Response
    {
        $file = $query((int) $request->user()->id, $payment);

        return response($file->bytes, 200, [
            'Content-Type' => $file->mime,
            'Content-Disposition' => 'inline; filename="'.$file->filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadEvidence(Request $request, int $payment, DownloadEvidenceQuery $query): Response
    {
        $file = $query((int) $request->user()->id, $payment);

        return response($file->bytes, 200, [
            'Content-Type' => $file->mime,
            'Content-Disposition' => 'inline; filename="'.$file->filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
