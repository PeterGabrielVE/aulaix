<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    account: { type: Object, required: true },
});

const collectibleCharges = computed(() =>
    props.account.charges.filter((c) => c.status === 'pending' || c.status === 'partial'),
);

const reportForm = useForm({
    method: 'pago_movil',
    currency: 'VES',
    amount: '',
    exchange_rate: props.account.settings.exchangeRateDecimal ?? '',
    reference: '',
    paid_on: new Date().toISOString().slice(0, 10),
    notes: '',
    charge_ids: [],
    evidence: null,
});

function onFileChange(event) {
    reportForm.evidence = event.target.files?.[0] ?? null;
}

function submitReport() {
    reportForm
        .transform((data) => ({
            method: data.method,
            currency: data.currency,
            amount: data.amount,
            exchange_rate: data.currency === 'VES' ? data.exchange_rate : null,
            reference: data.reference,
            paid_on: data.paid_on,
            notes: data.notes,
            allocations: data.charge_ids.map((id) => ({ charge_id: Number(id) })),
            evidence: data.evidence,
        }))
        .post(route('guardian.billing.report', { student: props.account.student.studentId }), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => reportForm.reset('amount', 'reference', 'notes', 'charge_ids', 'evidence'),
        });
}
</script>

<template>
    <Head :title="`Pagos de ${account.student.fullName}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold text-gray-900">Estado de cuenta y pagos</h1>
                    <p class="mt-0.5 text-sm text-gray-700">
                        {{ account.student.fullName }}
                        <span v-if="account.student.sectionLabel"> · {{ account.student.sectionLabel }}</span>
                    </p>
                </div>
                <Link
                    :href="route('my-students.show', { student: account.student.studentId })"
                    class="text-sm font-medium text-indigo-700 underline hover:text-indigo-900"
                >
                    Volver al portal del estudiante
                </Link>
            </div>
        </template>

        <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <section aria-label="Resumen de cuenta del representado" class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div class="rounded-lg border border-gray-200 bg-white p-4">
                    <p class="text-xs text-gray-600">Facturado (USD)</p>
                    <p class="mt-1 text-lg font-bold text-gray-900">$ {{ account.totals.billedUsdFormatted }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white p-4">
                    <p class="text-xs text-gray-600">Pagado (USD)</p>
                    <p class="mt-1 text-lg font-bold text-emerald-800">$ {{ account.totals.paidUsdFormatted }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white p-4">
                    <p class="text-xs text-gray-600">Saldo pendiente</p>
                    <p class="mt-1 text-lg font-bold text-amber-900">$ {{ account.totals.balanceUsdFormatted }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white p-4">
                    <p class="text-xs text-gray-600">Vencido</p>
                    <p class="mt-1 text-lg font-bold text-red-800">$ {{ account.totals.overdueUsdFormatted }}</p>
                </div>
            </section>

            <section
                v-if="account.settings.paymentInstructions || account.settings.exchangeRateFormatted"
                aria-labelledby="bank-info-heading"
                class="rounded-lg border border-indigo-200 bg-indigo-50/50 p-4 text-sm text-gray-900"
            >
                <h2 id="bank-info-heading" class="font-semibold text-indigo-950">Datos bancarios y tasa de referencia</h2>
                <p v-if="account.settings.exchangeRateFormatted" class="mt-1">
                    Tasa de referencia vigente: <strong>Bs. {{ account.settings.exchangeRateFormatted }} por 1 USD</strong>
                </p>
                <p v-if="account.settings.paymentInstructions" class="mt-1 whitespace-pre-line text-gray-800">
                    {{ account.settings.paymentInstructions }}
                </p>
            </section>

            <section aria-labelledby="guardian-charges-heading" class="overflow-hidden rounded-lg border border-gray-200 bg-white p-5 shadow-xs">
                <h2 id="guardian-charges-heading" class="text-base font-semibold text-gray-900">Cargos del año escolar</h2>
                <p v-if="account.charges.length === 0" class="mt-2 text-sm text-gray-700">
                    No hay cargos registrados para este año escolar.
                </p>
                <div v-else tabindex="0" class="mt-3 overflow-x-auto focus:outline-hidden focus:ring-2 focus:ring-indigo-700">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Concepto</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Vencimiento</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Neto USD</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Saldo USD</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="c in account.charges" :key="c.id">
                                <td class="px-3 py-2 font-medium text-gray-900">{{ c.description }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ c.dueDate }}</td>
                                <td class="px-3 py-2 text-right text-gray-900">$ {{ c.netUsdFormatted }}</td>
                                <td class="px-3 py-2 text-right font-semibold text-gray-900">$ {{ c.remainingUsdFormatted }}</td>
                                <td class="px-3 py-2 text-gray-700">
                                    {{ c.statusLabel }}
                                    <span v-if="c.isOverdue" class="ml-1 text-xs font-semibold text-red-800">(vencido {{ c.daysOverdue }} d)</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section v-if="collectibleCharges.length > 0" aria-labelledby="report-heading" class="rounded-lg border border-gray-200 bg-white p-5 shadow-xs">
                <h2 id="report-heading" class="text-base font-semibold text-gray-900">Reportar pago realizado</h2>
                <p class="mt-1 text-sm text-gray-700">
                    El pago quedará en estado «Pendiente de verificación» hasta que la administración del plantel lo concilie y emita el recibo interno.
                </p>

                <form class="mt-4 space-y-4" @submit.prevent="submitReport">
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-900">Selecciona los cargos que estás pagando</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="c in collectibleCharges"
                                :key="c.id"
                                class="flex items-center gap-2 rounded-md border border-gray-200 p-2 text-sm text-gray-900"
                            >
                                <input v-model="reportForm.charge_ids" type="checkbox" :value="c.id" class="rounded border-gray-300 text-indigo-700" />
                                <span>{{ c.description }} (saldo $ {{ c.remainingUsdFormatted }})</span>
                            </label>
                        </div>
                    </fieldset>

                    <div class="grid gap-3 sm:grid-cols-4">
                        <div>
                            <label for="rep-method" class="block text-sm font-medium text-gray-900">Método</label>
                            <select id="rep-method" v-model="reportForm.method" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900">
                                <option value="pago_movil">Pago Móvil</option>
                                <option value="transferencia">Transferencia</option>
                                <option value="zelle">Zelle</option>
                                <option value="efectivo_usd">Efectivo USD</option>
                                <option value="efectivo_ves">Efectivo VES</option>
                                <option value="otro">Otro</option>
                            </select>
                        </div>
                        <div>
                            <label for="rep-currency" class="block text-sm font-medium text-gray-900">Moneda</label>
                            <select id="rep-currency" v-model="reportForm.currency" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900">
                                <option value="VES">VES (Bolívares)</option>
                                <option value="USD">USD</option>
                            </select>
                        </div>
                        <div>
                            <label for="rep-amount" class="block text-sm font-medium text-gray-900">Monto pagado</label>
                            <input id="rep-amount" v-model="reportForm.amount" type="text" required placeholder="2500.00" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                        <div v-if="reportForm.currency === 'VES'">
                            <label for="rep-rate" class="block text-sm font-medium text-gray-900">Tasa Bs./USD</label>
                            <input id="rep-rate" v-model="reportForm.exchange_rate" type="text" required placeholder="46.2500" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label for="rep-reference" class="block text-sm font-medium text-gray-900">Número de referencia</label>
                            <input id="rep-reference" v-model="reportForm.reference" type="text" maxlength="120" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                        <div>
                            <label for="rep-date" class="block text-sm font-medium text-gray-900">Fecha del pago</label>
                            <input id="rep-date" v-model="reportForm.paid_on" type="date" required class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                        <div>
                            <label for="rep-evidence" class="block text-sm font-medium text-gray-900">Comprobante (PNG, JPG, WEBP o PDF, máx. 5 MB)</label>
                            <input
                                id="rep-evidence"
                                type="file"
                                accept=".png,.jpg,.jpeg,.webp,.pdf"
                                class="mt-1 block w-full text-xs text-gray-900"
                                @change="onFileChange"
                            />
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="reportForm.processing || reportForm.charge_ids.length === 0"
                        class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800 disabled:opacity-50"
                    >
                        Enviar reporte de pago
                    </button>
                </form>
            </section>

            <section aria-labelledby="guardian-payments-heading" class="overflow-hidden rounded-lg border border-gray-200 bg-white p-5 shadow-xs">
                <h2 id="guardian-payments-heading" class="text-base font-semibold text-gray-900">Historial de pagos y recibos</h2>
                <p v-if="account.payments.length === 0" class="mt-2 text-sm text-gray-700">
                    Aún no hay pagos registrados para este representado.
                </p>
                <div v-else tabindex="0" class="mt-3 overflow-x-auto focus:outline-hidden focus:ring-2 focus:ring-indigo-700">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Fecha</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Método</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Monto</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Estado</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Recibo</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="p in account.payments" :key="p.id">
                                <td class="px-3 py-2 text-gray-700">{{ p.paidOn }}</td>
                                <td class="px-3 py-2 text-gray-900">{{ p.methodLabel }}</td>
                                <td class="px-3 py-2 text-right font-medium text-gray-900">
                                    {{ p.originalAmountFormatted }} ($ {{ p.usdEquivalentFormatted }})
                                </td>
                                <td class="px-3 py-2 text-gray-700">
                                    {{ p.statusLabel }}
                                    <p v-if="p.rejectionReason" class="text-xs text-red-800">Motivo: {{ p.rejectionReason }}</p>
                                    <p v-if="p.voidReason" class="text-xs text-red-800">Anulado: {{ p.voidReason }}</p>
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <a
                                        v-if="p.receiptNumber"
                                        :href="route('billing.receipts.download', { payment: p.id })"
                                        target="_blank"
                                        rel="noopener"
                                        class="font-semibold text-indigo-700 underline hover:text-indigo-900"
                                    >
                                        Descargar {{ p.receiptNumber }}
                                    </a>
                                    <span v-else class="text-xs text-gray-600">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
