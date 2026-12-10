<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

const props = defineProps({
    dashboard: { type: Object, required: true },
});

const TABS = [
    { id: 'accounts', label: 'Morosidad y cuentas' },
    { id: 'reconciliation', label: 'Conciliación pendiente' },
    { id: 'concepts', label: 'Conceptos y cargos' },
    { id: 'settings', label: 'Configuración' },
];

const activeTab = ref('accounts');
const tabRefs = ref([]);

const filters = reactive({
    year: props.dashboard.selectedYearId ?? '',
    status: props.dashboard.filters.status ?? 'all',
    search: props.dashboard.filters.search ?? '',
});

const settingsForm = useForm({
    exchange_rate: props.dashboard.settings.exchangeRateDecimal ?? '',
    payment_instructions: props.dashboard.settings.paymentInstructions ?? '',
});

const conceptForm = useForm({
    school_year_id: props.dashboard.selectedYearId ?? '',
    name: '',
    type: 'mensualidad',
    amount_usd: '',
    scope_type: 'all',
    scope_values: [],
    due_day: 5,
});

const generateForm = useForm({
    concept_id: props.dashboard.concepts[0]?.id ?? '',
    period_key: '',
    due_date: '',
});

const rejectState = reactive({
    paymentId: null,
    reason: '',
});

const reminderForm = useForm({
    school_year_id: props.dashboard.selectedYearId ?? '',
});

function selectTab(id) {
    activeTab.value = id;
}

function onTabKeydown(event, index) {
    let next = null;
    if (event.key === 'ArrowRight') next = (index + 1) % TABS.length;
    else if (event.key === 'ArrowLeft') next = (index - 1 + TABS.length) % TABS.length;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = TABS.length - 1;

    if (next !== null) {
        event.preventDefault();
        activeTab.value = TABS[next].id;
        tabRefs.value[next]?.focus();
    }
}

function applyFilters() {
    router.get(
        route('billing.index'),
        {
            year: filters.year || undefined,
            status: filters.status !== 'all' ? filters.status : undefined,
            search: filters.search.trim() || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function submitSettings() {
    settingsForm.put(route('billing.settings.update'), { preserveScroll: true });
}

function submitConcept() {
    conceptForm.school_year_id = props.dashboard.selectedYearId;
    conceptForm.post(route('billing.concepts.store'), {
        preserveScroll: true,
        onSuccess: () => conceptForm.reset('name', 'amount_usd'),
    });
}

function toggleConcept(concept) {
    router.post(
        route('billing.concepts.toggle', { concept: concept.id }),
        { active: !concept.active },
        { preserveScroll: true },
    );
}

function submitGenerate() {
    generateForm.post(route('billing.charges.generate'), {
        preserveScroll: true,
        onSuccess: () => generateForm.reset('period_key', 'due_date'),
    });
}

function approvePayment(paymentId) {
    router.post(route('billing.payments.approve', { payment: paymentId }), {}, { preserveScroll: true });
}

function submitReject() {
    if (!rejectState.paymentId || !rejectState.reason.trim()) return;

    router.post(
        route('billing.payments.reject', { payment: rejectState.paymentId }),
        { reason: rejectState.reason },
        {
            preserveScroll: true,
            onSuccess: () => {
                rejectState.paymentId = null;
                rejectState.reason = '';
            },
        },
    );
}

function sendAllOverdueReminders() {
    reminderForm.school_year_id = props.dashboard.selectedYearId;
    reminderForm.post(route('billing.reminders.send'), { preserveScroll: true });
}

function statusBadgeClass(status) {
    if (status === 'moroso') return 'bg-red-100 text-red-900';
    if (status === 'pendiente') return 'bg-amber-100 text-amber-950';
    return 'bg-emerald-100 text-emerald-900';
}

function statusLabel(status) {
    if (status === 'moroso') return 'Moroso';
    if (status === 'pendiente') return 'Pendiente';
    return 'Al día';
}
</script>

<template>
    <Head title="Pagos y cobranza" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-gray-900">Pagos y cobranza</h1>
            <p class="mt-1 text-sm text-gray-700">
                Aranceles en USD, pagos en USD o bolívares con tasa registrada, conciliación y seguimiento de morosidad.
            </p>
        </template>

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <section aria-label="Resumen financiero del año escolar" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-gray-600">Facturado neto (USD)</p>
                    <p class="mt-1 text-xl font-bold text-gray-900">$ {{ dashboard.summary.billedUsdFormatted }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-gray-600">Cobrado (USD)</p>
                    <p class="mt-1 text-xl font-bold text-emerald-800">$ {{ dashboard.summary.collectedUsdFormatted }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-gray-600">Saldo pendiente (USD)</p>
                    <p class="mt-1 text-xl font-bold text-amber-900">$ {{ dashboard.summary.pendingUsdFormatted }}</p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-gray-600">Vencido en mora (USD)</p>
                    <p class="mt-1 text-xl font-bold text-red-800">$ {{ dashboard.summary.overdueUsdFormatted }}</p>
                    <p class="mt-0.5 text-xs text-gray-600">
                        {{ dashboard.summary.overdueStudentsCount }} en mora · {{ dashboard.summary.pendingVerificationCount }} por conciliar
                    </p>
                </div>
            </section>

            <section aria-label="Módulos de cobranza" class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
                <div
                    role="tablist"
                    aria-label="Secciones de pagos"
                    class="flex flex-wrap gap-1 border-b border-gray-200 bg-gray-50 p-2"
                >
                    <button
                        v-for="(tab, index) in TABS"
                        :key="tab.id"
                        :ref="(el) => { tabRefs[index] = el; }"
                        :id="`billing-tab-${tab.id}`"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.id ? 'true' : 'false'"
                        :aria-controls="`billing-panel-${tab.id}`"
                        :tabindex="activeTab === tab.id ? 0 : -1"
                        class="rounded-md px-3 py-2 text-sm font-medium focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                        :class="activeTab === tab.id ? 'bg-indigo-700 text-white' : 'text-gray-800 hover:bg-gray-200'"
                        @click="selectTab(tab.id)"
                        @keydown="onTabKeydown($event, index)"
                    >
                        {{ tab.label }}
                        <span
                            v-if="tab.id === 'reconciliation' && dashboard.summary.pendingVerificationCount > 0"
                            class="ml-1.5 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-950"
                        >
                            {{ dashboard.summary.pendingVerificationCount }}
                        </span>
                    </button>
                </div>

                <!-- Tab 1: Accounts & Arrears -->
                <div
                    v-show="activeTab === 'accounts'"
                    id="billing-panel-accounts"
                    role="tabpanel"
                    aria-labelledby="billing-tab-accounts"
                    class="space-y-4 p-5"
                >
                    <form class="grid gap-3 sm:flex sm:flex-wrap sm:items-end" @submit.prevent="applyFilters">
                        <div class="min-w-0">
                            <label for="billing-year" class="block text-xs font-medium text-gray-800">Año escolar</label>
                            <select
                                id="billing-year"
                                v-model="filters.year"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700 sm:w-auto"
                            >
                                <option v-for="y in dashboard.schoolYears" :key="y.id" :value="y.id">{{ y.name }}</option>
                            </select>
                        </div>

                        <div class="min-w-0">
                            <label for="billing-status" class="block text-xs font-medium text-gray-800">Estado</label>
                            <select
                                id="billing-status"
                                v-model="filters.status"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700 sm:w-auto"
                            >
                                <option value="all">Todos</option>
                                <option value="moroso">Morosos</option>
                                <option value="pendiente">Pendientes</option>
                                <option value="al_dia">Al día</option>
                            </select>
                        </div>

                        <div class="min-w-0 sm:flex-1">
                            <label for="billing-search" class="block text-xs font-medium text-gray-800">Buscar estudiante</label>
                            <input
                                id="billing-search"
                                v-model="filters.search"
                                type="search"
                                placeholder="Nombre, cédula o sección…"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                            />
                        </div>

                        <button
                            type="submit"
                            class="w-full rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800 focus:outline-hidden focus:ring-2 focus:ring-indigo-700 sm:w-auto"
                        >
                            Filtrar
                        </button>

                        <button
                            v-if="dashboard.canManage && dashboard.selectedYearId"
                            type="button"
                            class="w-full rounded-md border border-indigo-700 bg-white px-4 py-2 text-sm font-semibold text-indigo-800 hover:bg-indigo-50 focus:outline-hidden focus:ring-2 focus:ring-indigo-700 sm:w-auto"
                            @click="sendAllOverdueReminders"
                        >
                            Enviar recordatorios a morosos
                        </button>
                    </form>

                    <p v-if="dashboard.students.length === 0" class="py-6 text-center text-sm text-gray-700">
                        No hay estudiantes que coincidan con el filtro seleccionado.
                    </p>

                    <div v-else tabindex="0" class="overflow-x-auto focus:outline-hidden focus:ring-2 focus:ring-indigo-700">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Estudiante</th>
                                    <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Sección</th>
                                    <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Estado</th>
                                    <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Saldo USD</th>
                                    <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Vencido USD</th>
                                    <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Mora</th>
                                    <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="row in dashboard.students" :key="row.studentId">
                                    <td class="px-3 py-2">
                                        <p class="font-medium text-gray-900">{{ row.fullName }}</p>
                                        <p class="text-xs text-gray-600">{{ row.identification }}</p>
                                    </td>
                                    <td class="px-3 py-2 text-gray-700">{{ row.sectionLabel }}</td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="statusBadgeClass(row.status)">
                                            {{ statusLabel(row.status) }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-right font-medium text-gray-900">$ {{ row.balanceUsdFormatted }}</td>
                                    <td class="px-3 py-2 text-right font-semibold text-red-800">$ {{ row.overdueUsdFormatted }}</td>
                                    <td class="px-3 py-2 text-right text-gray-700">
                                        {{ row.maxDaysOverdue > 0 ? `${row.maxDaysOverdue} días` : '—' }}
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <Link
                                            :href="route('billing.students.show', { student: row.studentId })"
                                            class="font-medium text-indigo-700 underline hover:text-indigo-900"
                                        >
                                            Ver cuenta
                                        </Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 2: Pending Reconciliation -->
                <div
                    v-show="activeTab === 'reconciliation'"
                    id="billing-panel-reconciliation"
                    role="tabpanel"
                    aria-labelledby="billing-tab-reconciliation"
                    class="space-y-4 p-5"
                >
                    <h2 class="text-base font-semibold text-gray-900">Pagos reportados por conciliar</h2>

                    <p v-if="dashboard.pendingPayments.length === 0" class="text-sm text-gray-700">
                        No hay pagos pendientes de verificación en este año escolar.
                    </p>

                    <div v-else class="space-y-3">
                        <article
                            v-for="payment in dashboard.pendingPayments"
                            :key="payment.id"
                            class="rounded-lg border border-gray-200 p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-gray-900">{{ payment.studentName }}</p>
                                    <p class="text-sm text-gray-700">
                                        {{ payment.methodLabel }} · {{ payment.originalAmountFormatted }}
                                        <span v-if="payment.exchangeRateFormatted">(tasa Bs. {{ payment.exchangeRateFormatted }})</span>
                                        → <strong>$ {{ payment.usdEquivalentFormatted }} USD</strong>
                                    </p>
                                    <p class="text-xs text-gray-600">
                                        Fecha: {{ payment.paidOn }} · Referencia: {{ payment.reference ?? 'Sin referencia' }}
                                    </p>
                                    <p v-if="payment.notes" class="mt-1 text-xs text-gray-700">{{ payment.notes }}</p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <a
                                        v-if="payment.hasEvidence"
                                        :href="route('billing.evidence.download', { payment: payment.id })"
                                        target="_blank"
                                        rel="noopener"
                                        class="rounded-md border border-gray-400 bg-white px-3 py-1.5 text-xs font-semibold text-gray-900 hover:bg-gray-100"
                                    >
                                        Ver comprobante
                                    </a>
                                    <button
                                        v-if="dashboard.canManage"
                                        type="button"
                                        class="rounded-md bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
                                        @click="approvePayment(payment.id)"
                                    >
                                        Aprobar y emitir recibo
                                    </button>
                                    <button
                                        v-if="dashboard.canManage"
                                        type="button"
                                        class="rounded-md border border-red-700 bg-white px-3 py-1.5 text-xs font-semibold text-red-800 hover:bg-red-50"
                                        @click="rejectState.paymentId = payment.id; rejectState.reason = ''"
                                    >
                                        Rechazar
                                    </button>
                                </div>
                            </div>

                            <form
                                v-if="dashboard.canManage && rejectState.paymentId === payment.id"
                                class="mt-3 flex flex-wrap items-end gap-2 border-t border-gray-100 pt-3"
                                @submit.prevent="submitReject"
                            >
                                <div class="min-w-0 flex-1">
                                    <label :for="`reject-reason-${payment.id}`" class="block text-xs font-medium text-gray-900">
                                        Motivo del rechazo
                                    </label>
                                    <input
                                        :id="`reject-reason-${payment.id}`"
                                        v-model="rejectState.reason"
                                        type="text"
                                        required
                                        maxlength="255"
                                        placeholder="Ej. Referencia no coincide con estado de cuenta bancario"
                                        class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    class="rounded-md bg-red-700 px-3 py-2 text-xs font-semibold text-white hover:bg-red-800"
                                >
                                    Confirmar rechazo
                                </button>
                            </form>
                        </article>
                    </div>
                </div>

                <!-- Tab 3: Concepts & Batch Charge Generation -->
                <div
                    v-show="activeTab === 'concepts'"
                    id="billing-panel-concepts"
                    role="tabpanel"
                    aria-labelledby="billing-tab-concepts"
                    class="space-y-6 p-5"
                >
                    <div class="grid gap-6 lg:grid-cols-2">
                        <div v-if="dashboard.canManage && dashboard.selectedYearId" class="space-y-3 rounded-lg border border-gray-200 p-4">
                            <h2 class="text-base font-semibold text-gray-900">Nuevo concepto de cobro</h2>
                            <form class="space-y-3" @submit.prevent="submitConcept">
                                <div>
                                    <label for="concept-name" class="block text-sm font-medium text-gray-900">Nombre</label>
                                    <input id="concept-name" v-model="conceptForm.name" type="text" required maxlength="120" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                                </div>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <label for="concept-type" class="block text-sm font-medium text-gray-900">Tipo</label>
                                        <select id="concept-type" v-model="conceptForm.type" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900">
                                            <option value="mensualidad">Mensualidad</option>
                                            <option value="inscripcion">Inscripción</option>
                                            <option value="otro">Otro</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="concept-amount" class="block text-sm font-medium text-gray-900">Monto USD</label>
                                        <input id="concept-amount" v-model="conceptForm.amount_usd" type="text" required placeholder="80.00" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                                    </div>
                                    <div>
                                        <label for="concept-due-day" class="block text-sm font-medium text-gray-900">Día vencimiento</label>
                                        <input id="concept-due-day" v-model.number="conceptForm.due_day" type="number" min="1" max="28" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                                    </div>
                                </div>
                                <button type="submit" :disabled="conceptForm.processing" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                                    Crear concepto
                                </button>
                            </form>
                        </div>

                        <div v-if="dashboard.canManage && dashboard.concepts.length > 0" class="space-y-3 rounded-lg border border-gray-200 p-4">
                            <h2 class="text-base font-semibold text-gray-900">Emitir cargos en lote</h2>
                            <form class="space-y-3" @submit.prevent="submitGenerate">
                                <div>
                                    <label for="gen-concept" class="block text-sm font-medium text-gray-900">Concepto</label>
                                    <select id="gen-concept" v-model="generateForm.concept_id" required class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900">
                                        <option v-for="c in dashboard.concepts.filter((x) => x.active)" :key="c.id" :value="c.id">
                                            {{ c.name }} ($ {{ c.amountUsdFormatted }})
                                        </option>
                                    </select>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label for="gen-period" class="block text-sm font-medium text-gray-900">Período (ej. 2026-10)</label>
                                        <input id="gen-period" v-model="generateForm.period_key" type="text" required maxlength="40" placeholder="2026-10" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                                    </div>
                                    <div>
                                        <label for="gen-due" class="block text-sm font-medium text-gray-900">Fecha de vencimiento</label>
                                        <input id="gen-due" v-model="generateForm.due_date" type="date" required class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900" />
                                    </div>
                                </div>
                                <button type="submit" :disabled="generateForm.processing" class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                                    Generar cargos
                                </button>
                            </form>
                        </div>
                    </div>

                    <div tabindex="0" class="overflow-x-auto focus:outline-hidden focus:ring-2 focus:ring-indigo-700">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Concepto</th>
                                    <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Tipo</th>
                                    <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Monto USD</th>
                                    <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Estado</th>
                                    <th v-if="dashboard.canManage" scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="c in dashboard.concepts" :key="c.id">
                                    <td class="px-3 py-2 font-medium text-gray-900">{{ c.name }}</td>
                                    <td class="px-3 py-2 text-gray-700">{{ c.typeLabel }}</td>
                                    <td class="px-3 py-2 text-right font-semibold text-gray-900">$ {{ c.amountUsdFormatted }}</td>
                                    <td class="px-3 py-2 text-gray-700">{{ c.active ? 'Activo' : 'Inactivo' }}</td>
                                    <td v-if="dashboard.canManage" class="px-3 py-2 text-right">
                                        <button type="button" class="text-xs font-semibold text-indigo-700 underline" @click="toggleConcept(c)">
                                            {{ c.active ? 'Desactivar' : 'Reactivar' }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 4: Settings -->
                <div
                    v-show="activeTab === 'settings'"
                    id="billing-panel-settings"
                    role="tabpanel"
                    aria-labelledby="billing-tab-settings"
                    class="space-y-4 p-5"
                >
                    <h2 class="text-base font-semibold text-gray-900">Tasa de cambio de referencia y datos bancarios</h2>
                    <form class="max-w-2xl space-y-4" @submit.prevent="submitSettings">
                        <div>
                            <label for="settings-rate" class="block text-sm font-medium text-gray-900">Tasa de cambio referencial (Bs. por 1 USD)</label>
                            <input
                                id="settings-rate"
                                v-model="settingsForm.exchange_rate"
                                type="text"
                                :disabled="!dashboard.canManage"
                                placeholder="46.2500"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 disabled:bg-gray-100"
                            />
                        </div>
                        <div>
                            <label for="settings-instructions" class="block text-sm font-medium text-gray-900">
                                Datos bancarios y Pago Móvil visibles para representantes
                            </label>
                            <textarea
                                id="settings-instructions"
                                v-model="settingsForm.payment_instructions"
                                rows="4"
                                maxlength="2000"
                                :disabled="!dashboard.canManage"
                                placeholder="Banco, número de cuenta, Pago Móvil, RIF y titular…"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 disabled:bg-gray-100"
                            />
                        </div>
                        <button
                            v-if="dashboard.canManage"
                            type="submit"
                            :disabled="settingsForm.processing"
                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800"
                        >
                            Guardar configuración
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
