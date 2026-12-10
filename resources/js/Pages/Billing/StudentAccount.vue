<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps({
    account: { type: Object, required: true },
});

const collectibleCharges = computed(() =>
    props.account.charges.filter((c) => c.status === 'pending' || c.status === 'partial'),
);

const paymentForm = useForm({
    student_id: props.account.student.studentId,
    method: 'pago_movil',
    currency: 'VES',
    amount: '',
    exchange_rate: props.account.settings.exchangeRateDecimal ?? '',
    reference: '',
    paid_on: new Date().toISOString().slice(0, 10),
    notes: '',
    charge_ids: [],
});

const discountForm = useForm({
    school_year_id: props.account.selectedYearId ?? '',
    student_id: props.account.student.studentId,
    concept_id: '',
    discount_type: 'percentage',
    value: '',
    reason: '',
});

const voidState = reactive({
    kind: null, // 'charge' | 'payment'
    id: null,
    reason: '',
});

function submitDirectPayment() {
    const allocations = paymentForm.charge_ids.map((id) => ({ charge_id: Number(id) }));

    router.post(
        route('billing.payments.store'),
        {
            student_id: paymentForm.student_id,
            method: paymentForm.method,
            currency: paymentForm.currency,
            amount: paymentForm.amount,
            exchange_rate: paymentForm.currency === 'VES' ? paymentForm.exchange_rate : null,
            reference: paymentForm.reference,
            paid_on: paymentForm.paid_on,
            notes: paymentForm.notes,
            allocations,
        },
        {
            preserveScroll: true,
            onSuccess: () => paymentForm.reset('amount', 'reference', 'notes', 'charge_ids'),
        },
    );
}

function submitDiscount() {
    discountForm.school_year_id = props.account.selectedYearId;
    discountForm
        .transform((data) => ({
            ...data,
            concept_id: data.concept_id ? Number(data.concept_id) : null,
        }))
        .post(route('billing.discounts.store'), {
            preserveScroll: true,
            onSuccess: () => discountForm.reset('value', 'reason', 'concept_id'),
        });
}

function revokeDiscount(discountId) {
    router.delete(route('billing.discounts.destroy', { discount: discountId }), { preserveScroll: true });
}

function submitVoid() {
    if (!voidState.id || !voidState.reason.trim()) return;

    const targetRoute =
        voidState.kind === 'charge'
            ? route('billing.charges.void', { charge: voidState.id })
            : route('billing.payments.void', { payment: voidState.id });

    router.post(
        targetRoute,
        { reason: voidState.reason },
        {
            preserveScroll: true,
            onSuccess: () => {
                voidState.kind = null;
                voidState.id = null;
                voidState.reason = '';
            },
        },
    );
}
</script>

<template>
    <Head :title="`Cuenta de ${account.student.fullName}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold text-gray-900">Estado de cuenta — {{ account.student.fullName }}</h1>
                    <p class="mt-0.5 text-sm text-gray-700">
                        {{ account.student.identification }}
                        <span v-if="account.student.sectionLabel"> · {{ account.student.sectionLabel }}</span>
                    </p>
                </div>
                <Link :href="route('billing.index')" class="text-sm font-medium text-indigo-700 underline hover:text-indigo-900">
                    Volver a Pagos
                </Link>
            </div>
        </template>

        <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <section aria-label="Totales de la cuenta" class="grid grid-cols-2 gap-4 sm:grid-cols-4">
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

            <section v-if="account.canManage && collectibleCharges.length > 0" aria-labelledby="caja-heading" class="rounded-lg border border-gray-200 bg-white p-5 shadow-xs">
                <h2 id="caja-heading" class="text-base font-semibold text-gray-900">Registrar pago en caja</h2>
                <form class="mt-4 space-y-4" @submit.prevent="submitDirectPayment">
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-900">Cargos a abonar</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="c in collectibleCharges"
                                :key="c.id"
                                class="flex items-center gap-2 rounded-md border border-gray-200 p-2 text-sm text-gray-900"
                            >
                                <input v-model="paymentForm.charge_ids" type="checkbox" :value="c.id" class="rounded border-gray-300 text-indigo-700" />
                                <span>{{ c.description }} (saldo $ {{ c.remainingUsdFormatted }})</span>
                            </label>
                        </div>
                    </fieldset>

                    <div class="grid gap-3 sm:grid-cols-4">
                        <div>
                            <label for="pay-method" class="block text-sm font-medium text-gray-900">Método</label>
                            <select id="pay-method" v-model="paymentForm.method" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900">
                                <option value="efectivo_usd">Efectivo USD</option>
                                <option value="efectivo_ves">Efectivo VES</option>
                                <option value="pago_movil">Pago Móvil</option>
                                <option value="transferencia">Transferencia</option>
                                <option value="zelle">Zelle</option>
                                <option value="punto_venta">Punto de venta</option>
                                <option value="otro">Otro</option>
                            </select>
                        </div>
                        <div>
                            <label for="pay-currency" class="block text-sm font-medium text-gray-900">Moneda</label>
                            <select id="pay-currency" v-model="paymentForm.currency" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900">
                                <option value="USD">USD</option>
                                <option value="VES">VES (Bolívares)</option>
                            </select>
                        </div>
                        <div>
                            <label for="pay-amount" class="block text-sm font-medium text-gray-900">Monto</label>
                            <input id="pay-amount" v-model="paymentForm.amount" type="text" required placeholder="50.00" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                        <div v-if="paymentForm.currency === 'VES'">
                            <label for="pay-rate" class="block text-sm font-medium text-gray-900">Tasa Bs./USD</label>
                            <input id="pay-rate" v-model="paymentForm.exchange_rate" type="text" required placeholder="46.2500" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label for="pay-ref" class="block text-sm font-medium text-gray-900">Referencia</label>
                            <input id="pay-ref" v-model="paymentForm.reference" type="text" maxlength="120" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                        <div>
                            <label for="pay-date" class="block text-sm font-medium text-gray-900">Fecha de pago</label>
                            <input id="pay-date" v-model="paymentForm.paid_on" type="date" required class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                        <div>
                            <label for="pay-notes" class="block text-sm font-medium text-gray-900">Observaciones</label>
                            <input id="pay-notes" v-model="paymentForm.notes" type="text" maxlength="500" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="paymentForm.charge_ids.length === 0"
                        class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800 disabled:opacity-50"
                    >
                        Registrar pago y emitir recibo
                    </button>
                </form>
            </section>

            <section aria-labelledby="charges-heading" class="overflow-hidden rounded-lg border border-gray-200 bg-white p-5 shadow-xs">
                <h2 id="charges-heading" class="text-base font-semibold text-gray-900">Cargos emitidos</h2>
                <div tabindex="0" class="mt-3 overflow-x-auto focus:outline-hidden focus:ring-2 focus:ring-indigo-700">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Concepto</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Vencimiento</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Neto USD</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Pagado USD</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Saldo USD</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Estado</th>
                                <th v-if="account.canManage" scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="c in account.charges" :key="c.id">
                                <td class="px-3 py-2 font-medium text-gray-900">{{ c.description }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ c.dueDate }}</td>
                                <td class="px-3 py-2 text-right text-gray-900">$ {{ c.netUsdFormatted }}</td>
                                <td class="px-3 py-2 text-right text-emerald-800">$ {{ c.paidUsdFormatted }}</td>
                                <td class="px-3 py-2 text-right font-semibold text-gray-900">$ {{ c.remainingUsdFormatted }}</td>
                                <td class="px-3 py-2 text-gray-700">
                                    {{ c.statusLabel }}
                                    <span v-if="c.isOverdue" class="ml-1 text-xs font-semibold text-red-800">({{ c.daysOverdue }} d)</span>
                                </td>
                                <td v-if="account.canManage" class="px-3 py-2 text-right">
                                    <button
                                        v-if="c.status === 'pending' || c.status === 'waived'"
                                        type="button"
                                        class="text-xs font-semibold text-red-800 underline"
                                        @click="voidState.kind = 'charge'; voidState.id = c.id; voidState.reason = ''"
                                    >
                                        Anular
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="payments-heading" class="overflow-hidden rounded-lg border border-gray-200 bg-white p-5 shadow-xs">
                <h2 id="payments-heading" class="text-base font-semibold text-gray-900">Pagos y recibos</h2>
                <div tabindex="0" class="mt-3 overflow-x-auto focus:outline-hidden focus:ring-2 focus:ring-indigo-700">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Fecha</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Método / Ref.</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Pagado</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Equiv. USD</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Estado</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Documentos / Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="p in account.payments" :key="p.id">
                                <td class="px-3 py-2 text-gray-700">{{ p.paidOn }}</td>
                                <td class="px-3 py-2 text-gray-900">{{ p.methodLabel }} · {{ p.reference ?? '—' }}</td>
                                <td class="px-3 py-2 text-right text-gray-900">{{ p.originalAmountFormatted }}</td>
                                <td class="px-3 py-2 text-right font-semibold text-gray-900">$ {{ p.usdEquivalentFormatted }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ p.statusLabel }}</td>
                                <td class="px-3 py-2 text-right">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <a
                                            v-if="p.receiptNumber"
                                            :href="route('billing.receipts.download', { payment: p.id })"
                                            target="_blank"
                                            rel="noopener"
                                            class="text-xs font-semibold text-indigo-700 underline"
                                        >
                                            {{ p.receiptNumber }}
                                        </a>
                                        <a
                                            v-if="p.hasEvidence"
                                            :href="route('billing.evidence.download', { payment: p.id })"
                                            target="_blank"
                                            rel="noopener"
                                            class="text-xs font-semibold text-gray-800 underline"
                                        >
                                            Comprobante
                                        </a>
                                        <button
                                            v-if="account.canManage && p.status === 'approved'"
                                            type="button"
                                            class="text-xs font-semibold text-red-800 underline"
                                            @click="voidState.kind = 'payment'; voidState.id = p.id; voidState.reason = ''"
                                        >
                                            Anular
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <form v-if="account.canManage && voidState.id" class="mt-4 flex flex-wrap items-end gap-3 border-t border-gray-200 pt-4" @submit.prevent="submitVoid">
                    <div class="min-w-0 flex-1">
                        <label for="void-reason" class="block text-sm font-medium text-gray-900">
                            Motivo de anulación ({{ voidState.kind === 'charge' ? 'cargo' : 'pago' }} #{{ voidState.id }})
                        </label>
                        <input id="void-reason" v-model="voidState.reason" type="text" required maxlength="255" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                    </div>
                    <button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">
                        Confirmar anulación
                    </button>
                </form>
            </section>

            <section aria-labelledby="discounts-heading" class="rounded-lg border border-gray-200 bg-white p-5 shadow-xs">
                <h2 id="discounts-heading" class="text-base font-semibold text-gray-900">Becas y descuentos</h2>
                <ul v-if="account.discounts.length > 0" class="mt-3 divide-y divide-gray-100 text-sm">
                    <li v-for="d in account.discounts" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><strong>{{ d.label }}</strong> — {{ d.reason }}</span>
                        <button v-if="account.canManage" type="button" class="text-xs font-semibold text-red-800 underline" @click="revokeDiscount(d.id)">
                            Revocar
                        </button>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-gray-700">Sin becas o descuentos activos en este año escolar.</p>

                <form v-if="account.canManage && account.selectedYearId" class="mt-4 grid gap-3 border-t border-gray-200 pt-4 sm:grid-cols-4" @submit.prevent="submitDiscount">
                    <div>
                        <label for="disc-type" class="block text-xs font-medium text-gray-900">Tipo</label>
                        <select id="disc-type" v-model="discountForm.discount_type" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900">
                            <option value="percentage">Porcentaje (%)</option>
                            <option value="fixed_usd">Monto fijo (USD)</option>
                        </select>
                    </div>
                    <div>
                        <label for="disc-val" class="block text-xs font-medium text-gray-900">Valor</label>
                        <input id="disc-val" v-model="discountForm.value" type="text" required placeholder="25" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="disc-reason" class="block text-xs font-medium text-gray-900">Motivo</label>
                        <input id="disc-reason" v-model="discountForm.reason" type="text" required maxlength="255" placeholder="Beca académica" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                    </div>
                    <div class="sm:col-span-4">
                        <button type="submit" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                            Registrar beca / descuento
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
