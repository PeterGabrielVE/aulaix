<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    workspace: { type: Object, required: true },
});

const FEATURE_LABELS = {
    descriptive_report: 'Informes y observaciones',
    evaluation_plan: 'Plan de evaluación',
    announcement_draft: 'Borrador de comunicado',
    summons_draft: 'Borrador de citación',
    section_risk_summary: 'Resumen de sección',
};

const TABS = computed(() => {
    const items = [
        { id: 'reports', label: 'Informes y observaciones' },
        { id: 'plan', label: 'Plan de evaluación' },
    ];

    if (props.workspace.canDraftAnnouncements || props.workspace.canDraftSummons) {
        items.push({ id: 'messages', label: 'Comunicados y citaciones' });
    }

    items.push({ id: 'risk', label: 'Resumen de sección' });

    return items;
});

const activeTab = ref(TABS.value[0]?.id ?? 'reports');
const tabButtonRefs = ref([]);

const liveUsage = reactive({
    completed: props.workspace.usage?.completed ?? 0,
    remaining: props.workspace.usage?.remaining ?? 0,
    monthlyQuota: props.workspace.usage?.monthlyQuota ?? 0,
    failed: props.workspace.usage?.failed ?? 0,
    blocked: props.workspace.usage?.blocked ?? 0,
    periodMonth: props.workspace.usage?.periodMonth ?? '',
    byFeature: { ...(props.workspace.usage?.byFeature ?? {}) },
});

const usagePercentage = computed(() => {
    if (!props.workspace.usage || liveUsage.monthlyQuota <= 0) {
        return 0;
    }

    return Math.min(100, Math.round((liveUsage.completed / liveUsage.monthlyQuota) * 100));
});

const statusMessage = ref('');
const errorMessage = ref('');
const fieldErrors = ref({});
const busy = ref(false);
const copiedKey = ref('');

// 1. Descriptive report state
const reportForm = reactive({
    section_id: props.workspace.reportSections[0]?.id ?? '',
    student_id: props.workspace.reportSections[0]?.students?.[0]?.id ?? '',
    period: String(props.workspace.openTerm ?? '1'),
    literal: '',
    strengths: '',
    areas_to_improve: '',
});

const selectedReportSection = computed(() =>
    props.workspace.reportSections.find((s) => Number(s.id) === Number(reportForm.section_id)) ?? null,
);

watch(
    () => reportForm.section_id,
    () => {
        const students = selectedReportSection.value?.students ?? [];
        reportForm.student_id = students[0]?.id ?? '';
    },
);

const reportDraft = reactive({
    text: '',
    notice: '',
    remainingQuota: null,
});

// 2. Evaluation plan state
const planForm = reactive({
    section_id: props.workspace.planSections[0]?.id ?? '',
    subject_id: props.workspace.planSections[0]?.subjects?.[0]?.id ?? '',
    term: Number(props.workspace.openTerm ?? 1),
    topics: '',
    activity_count: 4,
});

const selectedPlanSection = computed(() =>
    props.workspace.planSections.find((s) => Number(s.id) === Number(planForm.section_id)) ?? null,
);

watch(
    () => planForm.section_id,
    () => {
        const subjects = selectedPlanSection.value?.subjects ?? [];
        planForm.subject_id = subjects[0]?.id ?? '';
    },
);

const planDraft = reactive({
    activities: [],
    totalWeight: 0,
    notice: '',
    remainingQuota: null,
});

// 3. Messages (Announcement & Summons) state
const messageKind = ref(props.workspace.canDraftAnnouncements ? 'announcement' : 'summons');

const announcementForm = reactive({
    topic: '',
    audience: 'Todos los representantes',
    tone: 'informative',
});

const announcementDraft = reactive({
    title: '',
    body: '',
    notice: '',
    remainingQuota: null,
});

const summonsForm = reactive({
    reason_category: 'academic',
    key_points: '',
});

const summonsDraft = reactive({
    detail: '',
    notice: '',
    remainingQuota: null,
});

// 4. Section risk summary state
const riskForm = reactive({
    section_id: props.workspace.riskSections[0]?.id ?? '',
    term: props.workspace.openTerm ? String(props.workspace.openTerm) : '',
});

const riskDraft = reactive({
    summary: '',
    insufficientData: false,
    metrics: null,
    notice: '',
    remainingQuota: null,
});

function readXsrfToken() {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : '';
}

function selectTab(id) {
    activeTab.value = id;
    errorMessage.value = '';
    fieldErrors.value = {};
    statusMessage.value = '';
}

function onTabKeydown(event, index) {
    const tabs = TABS.value;
    let nextIndex = null;

    if (event.key === 'ArrowRight') {
        nextIndex = (index + 1) % tabs.length;
    } else if (event.key === 'ArrowLeft') {
        nextIndex = (index - 1 + tabs.length) % tabs.length;
    } else if (event.key === 'Home') {
        nextIndex = 0;
    } else if (event.key === 'End') {
        nextIndex = tabs.length - 1;
    }

    if (nextIndex !== null) {
        event.preventDefault();
        selectTab(tabs[nextIndex].id);
        tabButtonRefs.value[nextIndex]?.focus();
    }
}

function syncRemainingUsage(remainingQuota, featureKey) {
    if (!props.workspace.usage || typeof remainingQuota !== 'number') {
        return;
    }

    liveUsage.remaining = remainingQuota;
    liveUsage.completed = Math.max(0, liveUsage.monthlyQuota - remainingQuota);
    liveUsage.byFeature[featureKey] = (liveUsage.byFeature[featureKey] ?? 0) + 1;
}

async function postAssistant(routeName, payload, featureKey) {
    busy.value = true;
    errorMessage.value = '';
    fieldErrors.value = {};
    statusMessage.value = '';
    copiedKey.value = '';

    try {
        const response = await fetch(route(routeName), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': readXsrfToken(),
            },
            body: JSON.stringify(payload),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            if (response.status === 422 && data.errors) {
                fieldErrors.value = data.errors;
                const firstGroup = Object.values(data.errors)[0];
                errorMessage.value = Array.isArray(firstGroup)
                    ? firstGroup[0]
                    : (data.message || 'Revisa los datos ingresados antes de generar el borrador.');
            } else if (response.status === 429) {
                errorMessage.value = 'Has alcanzado el límite temporal de solicitudes por minuto. Espera unos segundos e intenta de nuevo.';
            } else if (response.status === 503) {
                errorMessage.value = data.message || 'El servicio de IA no está disponible en este momento. Esta solicitud no descontó tu cuota mensual.';
                if (props.workspace.usage) {
                    liveUsage.failed += 1;
                }
            } else if (response.status === 403) {
                errorMessage.value = data.message || 'No tienes permiso para usar esta función en la sección o alcance seleccionado.';
            } else {
                errorMessage.value = data.message || 'No fue posible generar la sugerencia en este momento.';
            }

            return null;
        }

        if (typeof data.remainingQuota === 'number') {
            syncRemainingUsage(data.remainingQuota, featureKey);
        }

        return data;
    } catch {
        errorMessage.value = 'Error de conexión con el servidor. Verifica tu red e intenta de nuevo.';

        return null;
    } finally {
        busy.value = false;
    }
}

async function generateDescriptiveReport() {
    if (!props.workspace.activeYearId || !reportForm.section_id || !reportForm.student_id) {
        return;
    }

    const data = await postAssistant(
        'ai.descriptive-report',
        {
            school_year_id: props.workspace.activeYearId,
            section_id: Number(reportForm.section_id),
            student_id: Number(reportForm.student_id),
            period: reportForm.period,
            literal: reportForm.literal || null,
            strengths: reportForm.strengths,
            areas_to_improve: reportForm.areas_to_improve,
        },
        'descriptive_report',
    );

    if (data) {
        reportDraft.text = data.draft ?? '';
        reportDraft.notice = data.notice ?? '';
        reportDraft.remainingQuota = data.remainingQuota ?? null;
        statusMessage.value = 'Borrador de informe descriptivo listo para revisión.';
    }
}

async function generateEvaluationPlan() {
    if (!props.workspace.activeYearId || !planForm.section_id || !planForm.subject_id) {
        return;
    }

    const data = await postAssistant(
        'ai.evaluation-plan',
        {
            school_year_id: props.workspace.activeYearId,
            section_id: Number(planForm.section_id),
            subject_id: Number(planForm.subject_id),
            term: Number(planForm.term),
            topics: planForm.topics,
            activity_count: Number(planForm.activity_count),
        },
        'evaluation_plan',
    );

    if (data) {
        planDraft.activities = Array.isArray(data.activities) ? data.activities : [];
        planDraft.totalWeight = data.totalWeight ?? 0;
        planDraft.notice = data.notice ?? '';
        planDraft.remainingQuota = data.remainingQuota ?? null;
        statusMessage.value = 'Propuesta de plan de evaluación lista para revisión.';
    }
}

async function generateAnnouncement() {
    const data = await postAssistant(
        'ai.announcement',
        {
            topic: announcementForm.topic,
            audience: announcementForm.audience,
            tone: announcementForm.tone,
        },
        'announcement_draft',
    );

    if (data) {
        announcementDraft.title = data.title ?? '';
        announcementDraft.body = data.body ?? '';
        announcementDraft.notice = data.notice ?? '';
        announcementDraft.remainingQuota = data.remainingQuota ?? null;
        statusMessage.value = 'Borrador de comunicado listo para revisión.';
    }
}

async function generateSummons() {
    const data = await postAssistant(
        'ai.summons',
        {
            reason_category: summonsForm.reason_category,
            key_points: summonsForm.key_points,
        },
        'summons_draft',
    );

    if (data) {
        summonsDraft.detail = data.detail ?? '';
        summonsDraft.notice = data.notice ?? '';
        summonsDraft.remainingQuota = data.remainingQuota ?? null;
        statusMessage.value = 'Borrador de citación listo para revisión.';
    }
}

async function generateRiskSummary() {
    if (!props.workspace.activeYearId || !riskForm.section_id) {
        return;
    }

    const data = await postAssistant(
        'ai.section-risk',
        {
            school_year_id: props.workspace.activeYearId,
            section_id: Number(riskForm.section_id),
            term: riskForm.term ? Number(riskForm.term) : null,
        },
        'section_risk_summary',
    );

    if (data) {
        riskDraft.summary = data.summary ?? '';
        riskDraft.insufficientData = Boolean(data.insufficientData);
        riskDraft.metrics = data.metrics ?? null;
        riskDraft.notice = data.notice ?? '';
        riskDraft.remainingQuota = data.remainingQuota ?? null;
        statusMessage.value = 'Resumen pedagógico de la sección listo para revisión.';
    }
}

function formattedPlanText() {
    return planDraft.activities
        .map((a, idx) => `${idx + 1}. ${a.name} (${a.weight}%): ${a.description}`)
        .join('\n');
}

async function copyText(text, key) {
    if (!text) return;

    try {
        await navigator.clipboard.writeText(text);
        copiedKey.value = key;
        statusMessage.value = 'Borrador copiado al portapapeles.';
    } catch {
        errorMessage.value = 'No se pudo copiar automáticamente; selecciona el texto del borrador y cópialo manualmente.';
    }
}
</script>

<template>
    <Head title="Asistente IA" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-gray-900">Asistente IA</h1>
            <p class="mt-1 text-sm text-gray-700">
                Borradores pedagógicos y administrativos con seudonimización previa. Ninguna sugerencia se guarda ni se envía automáticamente.
            </p>
        </template>

        <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <section
                aria-label="Aviso de privacidad y revisión humana"
                class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950"
            >
                <p class="font-semibold">Revisión humana obligatoria y protección de datos</p>
                <p class="mt-1">
                    AulaX seudonimiza nombres, cédulas, teléfonos y correos antes de consultar el modelo y nunca incluye datos médicos ni de salud.
                    Revisa y edita cada borrador antes de copiarlo en evaluaciones, comunicados o citaciones.
                </p>
            </section>

            <div
                v-if="!workspace.enabled"
                role="status"
                class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900"
            >
                El Asistente IA está deshabilitado actualmente para este plantel. Si necesitas activarlo, comunícate con la administración de la plataforma.
            </div>

            <section
                v-if="workspace.usage"
                aria-labelledby="ai-usage-heading"
                class="rounded-lg border border-gray-200 bg-white p-5 shadow-xs"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 id="ai-usage-heading" class="text-base font-semibold text-gray-900">
                            Consumo mensual de IA ({{ liveUsage.periodMonth }})
                        </h2>
                        <p class="text-xs text-gray-600">
                            Las solicitudes fallidas por indisponibilidad del proveedor no descuentan tu cuota mensual.
                        </p>
                    </div>
                    <p class="text-sm font-semibold text-gray-900">
                        {{ liveUsage.completed }} / {{ liveUsage.monthlyQuota }} solicitudes completadas
                    </p>
                </div>

                <div
                    role="progressbar"
                    :aria-valuenow="liveUsage.completed"
                    aria-valuemin="0"
                    :aria-valuemax="liveUsage.monthlyQuota"
                    aria-label="Progreso de consumo mensual de solicitudes de IA"
                    class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-gray-200"
                >
                    <div
                        class="h-full rounded-full bg-indigo-700 transition-all"
                        :style="{ width: `${usagePercentage}%` }"
                    />
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div class="rounded-md bg-gray-50 p-3">
                        <dt class="text-xs text-gray-600">Disponibles este mes</dt>
                        <dd class="mt-1 text-base font-semibold text-gray-900">{{ liveUsage.remaining }}</dd>
                    </div>
                    <div class="rounded-md bg-gray-50 p-3">
                        <dt class="text-xs text-gray-600">Completadas</dt>
                        <dd class="mt-1 text-base font-semibold text-gray-900">{{ liveUsage.completed }}</dd>
                    </div>
                    <div class="rounded-md bg-gray-50 p-3">
                        <dt class="text-xs text-gray-600">Fallidas (sin cargo)</dt>
                        <dd class="mt-1 text-base font-semibold text-gray-900">{{ liveUsage.failed }}</dd>
                    </div>
                    <div class="rounded-md bg-gray-50 p-3">
                        <dt class="text-xs text-gray-600">Bloqueadas por cuota</dt>
                        <dd class="mt-1 text-base font-semibold text-gray-900">{{ liveUsage.blocked }}</dd>
                    </div>
                </dl>

                <div v-if="Object.keys(liveUsage.byFeature).length > 0" class="mt-4 border-t border-gray-100 pt-3">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-700">Desglose por asistente</h3>
                    <ul class="mt-2 flex flex-wrap gap-2 text-xs text-gray-800">
                        <li
                            v-for="(count, key) in liveUsage.byFeature"
                            :key="key"
                            class="rounded-full bg-indigo-50 px-3 py-1 font-medium text-indigo-900"
                        >
                            {{ FEATURE_LABELS[key] ?? key }}: {{ count }}
                        </li>
                    </ul>
                </div>
            </section>

            <div
                v-if="errorMessage"
                role="alert"
                class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900"
            >
                {{ errorMessage }}
            </div>

            <div
                v-if="statusMessage"
                role="status"
                aria-live="polite"
                class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-950"
            >
                {{ statusMessage }}
            </div>

            <section aria-label="Herramientas del Asistente IA" class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <div
                    role="tablist"
                    aria-label="Asistentes disponibles"
                    class="flex flex-wrap gap-1 border-b border-gray-200 bg-gray-50 p-2"
                >
                    <button
                        v-for="(tab, index) in TABS"
                        :key="tab.id"
                        :ref="(el) => { tabButtonRefs[index] = el; }"
                        :id="`ai-tab-${tab.id}`"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.id ? 'true' : 'false'"
                        :aria-controls="`ai-panel-${tab.id}`"
                        :tabindex="activeTab === tab.id ? 0 : -1"
                        class="rounded-md px-3 py-2 text-sm font-medium transition focus:outline-hidden focus:ring-2 focus:ring-indigo-600 focus:ring-offset-1"
                        :class="
                            activeTab === tab.id
                                ? 'bg-indigo-700 text-white shadow-xs'
                                : 'text-gray-800 hover:bg-gray-200'
                        "
                        @click="selectTab(tab.id)"
                        @keydown="onTabKeydown($event, index)"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <!-- Tab 1: Informes y observaciones -->
                <div
                    v-show="activeTab === 'reports'"
                    id="ai-panel-reports"
                    role="tabpanel"
                    aria-labelledby="ai-tab-reports"
                    class="p-5"
                >
                    <h2 class="text-base font-semibold text-gray-900">Borrador de informe descriptivo (Inicial y Primaria)</h2>
                    <p class="mt-1 text-sm text-gray-700">
                        Genera una observación pedagógica en español venezolano para revisar y copiar en la boleta descriptiva.
                    </p>

                    <p v-if="!workspace.activeYearId" class="mt-4 text-sm text-gray-700">
                        No hay un año escolar activo en este plantel.
                    </p>
                    <p v-else-if="workspace.reportSections.length === 0" class="mt-4 text-sm text-gray-700">
                        No tienes secciones de Educación Inicial o Primaria dentro de tu alcance en el año escolar activo.
                    </p>

                    <form v-else class="mt-4 space-y-4" @submit.prevent="generateDescriptiveReport">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="report-section" class="block text-sm font-medium text-gray-900">Sección</label>
                                <select
                                    id="report-section"
                                    v-model="reportForm.section_id"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option v-for="section in workspace.reportSections" :key="section.id" :value="section.id">
                                        {{ section.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label for="report-student" class="block text-sm font-medium text-gray-900">Estudiante</label>
                                <select
                                    id="report-student"
                                    v-model="reportForm.student_id"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option
                                        v-for="student in selectedReportSection?.students ?? []"
                                        :key="student.id"
                                        :value="student.id"
                                    >
                                        {{ student.fullName }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label for="report-period" class="block text-sm font-medium text-gray-900">Período</label>
                                <select
                                    id="report-period"
                                    v-model="reportForm.period"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option value="1">1.º lapso</option>
                                    <option value="2">2.º lapso</option>
                                    <option value="3">3.º lapso</option>
                                    <option value="final">Informe final</option>
                                </select>
                            </div>

                            <div>
                                <label for="report-literal" class="block text-sm font-medium text-gray-900">Literal orientativo (Primaria, opcional)</label>
                                <select
                                    id="report-literal"
                                    v-model="reportForm.literal"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option value="">Sin literal específico</option>
                                    <option value="A">A — Alcanzó todas las competencias</option>
                                    <option value="B">B — Alcanzó la mayoría de las competencias</option>
                                    <option value="C">C — Alcanzó las competencias básicas</option>
                                    <option value="D">D — Alcanzó algunas competencias con apoyo</option>
                                    <option value="E">E — Requiere fortalecimiento continuo</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label for="report-strengths" class="block text-sm font-medium text-gray-900">Fortalezas y logros observados</label>
                            <textarea
                                id="report-strengths"
                                v-model="reportForm.strengths"
                                rows="3"
                                maxlength="800"
                                placeholder="Ej. Participa activamente en lectura grupal y muestra autonomía en sus actividades."
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                            />
                        </div>

                        <div>
                            <label for="report-areas" class="block text-sm font-medium text-gray-900">Áreas por reforzar (opcional)</label>
                            <textarea
                                id="report-areas"
                                v-model="reportForm.areas_to_improve"
                                rows="2"
                                maxlength="800"
                                placeholder="Ej. Reforzar organización del cuaderno y operaciones básicas."
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                            />
                        </div>

                        <button
                            type="submit"
                            :disabled="busy || !workspace.enabled || !reportForm.student_id"
                            class="inline-flex items-center rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-indigo-800 focus:outline-hidden focus:ring-2 focus:ring-indigo-700 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ busy ? 'Generando borrador…' : 'Generar borrador descriptivo' }}
                        </button>
                    </form>

                    <div v-if="reportDraft.text" class="mt-6 space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/40 p-4">
                        <p class="text-xs font-semibold text-amber-950">{{ reportDraft.notice }}</p>
                        <div>
                            <label for="report-draft-output" class="block text-sm font-medium text-gray-900">Borrador editable</label>
                            <textarea
                                id="report-draft-output"
                                v-model="reportDraft.text"
                                rows="5"
                                class="mt-1 block w-full rounded-md border-gray-300 bg-white text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                            />
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center rounded-md border border-gray-400 bg-white px-3 py-1.5 text-sm font-medium text-gray-900 hover:bg-gray-100 focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                                @click="copyText(reportDraft.text, 'report')"
                            >
                                {{ copiedKey === 'report' ? 'Copiado' : 'Copiar borrador' }}
                            </button>
                            <span v-if="reportDraft.remainingQuota !== null" class="text-xs text-gray-700">
                                Cuota mensual restante: {{ reportDraft.remainingQuota }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Plan de evaluación -->
                <div
                    v-show="activeTab === 'plan'"
                    id="ai-panel-plan"
                    role="tabpanel"
                    aria-labelledby="ai-tab-plan"
                    class="p-5"
                >
                    <h2 class="text-base font-semibold text-gray-900">Propuesta de plan de evaluación (Media General)</h2>
                    <p class="mt-1 text-sm text-gray-700">
                        Sugiere entre 2 y 8 actividades evaluativas cuyas ponderaciones suman exactamente 100 %.
                    </p>

                    <p v-if="!workspace.activeYearId" class="mt-4 text-sm text-gray-700">
                        No hay un año escolar activo en este plantel.
                    </p>
                    <p v-else-if="workspace.planSections.length === 0" class="mt-4 text-sm text-gray-700">
                        No tienes secciones y materias de Media General dentro de tu alcance en el año escolar activo.
                    </p>

                    <form v-else class="mt-4 space-y-4" @submit.prevent="generateEvaluationPlan">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="plan-section" class="block text-sm font-medium text-gray-900">Sección</label>
                                <select
                                    id="plan-section"
                                    v-model="planForm.section_id"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option v-for="section in workspace.planSections" :key="section.id" :value="section.id">
                                        {{ section.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label for="plan-subject" class="block text-sm font-medium text-gray-900">Asignatura</label>
                                <select
                                    id="plan-subject"
                                    v-model="planForm.subject_id"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option
                                        v-for="subject in selectedPlanSection?.subjects ?? []"
                                        :key="subject.id"
                                        :value="subject.id"
                                    >
                                        {{ subject.name }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label for="plan-term" class="block text-sm font-medium text-gray-900">Lapso</label>
                                <select
                                    id="plan-term"
                                    v-model.number="planForm.term"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option :value="1">1.º lapso</option>
                                    <option :value="2">2.º lapso</option>
                                    <option :value="3">3.º lapso</option>
                                </select>
                            </div>

                            <div>
                                <label for="plan-count" class="block text-sm font-medium text-gray-900">Cantidad de actividades (2 a 8)</label>
                                <input
                                    id="plan-count"
                                    v-model.number="planForm.activity_count"
                                    type="number"
                                    min="2"
                                    max="8"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                />
                            </div>
                        </div>

                        <div>
                            <label for="plan-topics" class="block text-sm font-medium text-gray-900">Temas y objetivos del lapso</label>
                            <textarea
                                id="plan-topics"
                                v-model="planForm.topics"
                                rows="3"
                                maxlength="1000"
                                required
                                placeholder="Ej. Ecuaciones de primer grado, sistemas lineales y resolución de problemas aplicados."
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                            />
                        </div>

                        <button
                            type="submit"
                            :disabled="busy || !workspace.enabled || !planForm.subject_id"
                            class="inline-flex items-center rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-indigo-800 focus:outline-hidden focus:ring-2 focus:ring-indigo-700 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ busy ? 'Generando propuesta…' : 'Sugerir plan de evaluación' }}
                        </button>
                    </form>

                    <div v-if="planDraft.activities.length > 0" class="mt-6 space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/40 p-4">
                        <p class="text-xs font-semibold text-amber-950">{{ planDraft.notice }}</p>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 bg-white text-sm">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Actividad</th>
                                        <th scope="col" class="px-3 py-2 text-left font-semibold text-gray-900">Descripción</th>
                                        <th scope="col" class="px-3 py-2 text-right font-semibold text-gray-900">Peso</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="(activity, index) in planDraft.activities" :key="index">
                                        <td class="px-3 py-2 font-medium text-gray-900">{{ activity.name }}</td>
                                        <td class="px-3 py-2 text-gray-700">{{ activity.description }}</td>
                                        <td class="px-3 py-2 text-right font-semibold text-gray-900">{{ activity.weight }} %</td>
                                    </tr>
                                </tbody>
                                <tfoot class="bg-gray-50">
                                    <tr>
                                        <th scope="row" colspan="2" class="px-3 py-2 text-right font-semibold text-gray-900">Total</th>
                                        <td class="px-3 py-2 text-right font-bold text-indigo-900">{{ planDraft.totalWeight }} %</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center rounded-md border border-gray-400 bg-white px-3 py-1.5 text-sm font-medium text-gray-900 hover:bg-gray-100 focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                                @click="copyText(formattedPlanText(), 'plan')"
                            >
                                {{ copiedKey === 'plan' ? 'Copiado' : 'Copiar propuesta' }}
                            </button>
                            <span v-if="planDraft.remainingQuota !== null" class="text-xs text-gray-700">
                                Cuota mensual restante: {{ planDraft.remainingQuota }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Tab 3: Comunicados y citaciones -->
                <div
                    v-if="workspace.canDraftAnnouncements || workspace.canDraftSummons"
                    v-show="activeTab === 'messages'"
                    id="ai-panel-messages"
                    role="tabpanel"
                    aria-labelledby="ai-tab-messages"
                    class="space-y-5 p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-gray-900">Comunicados y citaciones</h2>
                            <p class="mt-1 text-sm text-gray-700">
                                Redacta borradores formales sin publicarlos ni enviarlos automáticamente a los representantes.
                            </p>
                        </div>

                        <div
                            v-if="workspace.canDraftAnnouncements && workspace.canDraftSummons"
                            class="inline-flex rounded-md border border-gray-300 bg-gray-50 p-0.5"
                            role="group"
                            aria-label="Tipo de borrador"
                        >
                            <button
                                type="button"
                                class="rounded px-3 py-1.5 text-xs font-semibold focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                                :class="messageKind === 'announcement' ? 'bg-indigo-700 text-white' : 'text-gray-800'"
                                @click="messageKind = 'announcement'"
                            >
                                Comunicado
                            </button>
                            <button
                                type="button"
                                class="rounded px-3 py-1.5 text-xs font-semibold focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                                :class="messageKind === 'summons' ? 'bg-indigo-700 text-white' : 'text-gray-800'"
                                @click="messageKind = 'summons'"
                            >
                                Citación
                            </button>
                        </div>
                    </div>

                    <div v-if="messageKind === 'announcement' && workspace.canDraftAnnouncements" class="space-y-4">
                        <form class="space-y-4" @submit.prevent="generateAnnouncement">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="ann-audience" class="block text-sm font-medium text-gray-900">Destinatarios</label>
                                    <input
                                        id="ann-audience"
                                        v-model="announcementForm.audience"
                                        type="text"
                                        maxlength="120"
                                        required
                                        class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                    />
                                </div>
                                <div>
                                    <label for="ann-tone" class="block text-sm font-medium text-gray-900">Tono</label>
                                    <select
                                        id="ann-tone"
                                        v-model="announcementForm.tone"
                                        class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                    >
                                        <option value="informative">Informativo</option>
                                        <option value="reminder">Recordatorio</option>
                                        <option value="urgent">Urgente</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label for="ann-topic" class="block text-sm font-medium text-gray-900">Tema e información clave</label>
                                <textarea
                                    id="ann-topic"
                                    v-model="announcementForm.topic"
                                    rows="3"
                                    maxlength="600"
                                    required
                                    placeholder="Ej. Reunión de entrega de boletas del primer lapso el próximo viernes a las 8:00 a. m."
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                />
                            </div>

                            <button
                                type="submit"
                                :disabled="busy || !workspace.enabled"
                                class="inline-flex items-center rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-indigo-800 focus:outline-hidden focus:ring-2 focus:ring-indigo-700 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {{ busy ? 'Redactando borrador…' : 'Generar borrador de comunicado' }}
                            </button>
                        </form>

                        <div v-if="announcementDraft.title || announcementDraft.body" class="space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/40 p-4">
                            <p class="text-xs font-semibold text-amber-950">{{ announcementDraft.notice }}</p>
                            <div>
                                <label for="ann-draft-title" class="block text-sm font-medium text-gray-900">Título sugerido</label>
                                <input
                                    id="ann-draft-title"
                                    v-model="announcementDraft.title"
                                    type="text"
                                    class="mt-1 block w-full rounded-md border-gray-300 bg-white text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                />
                            </div>
                            <div>
                                <label for="ann-draft-body" class="block text-sm font-medium text-gray-900">Cuerpo sugerido</label>
                                <textarea
                                    id="ann-draft-body"
                                    v-model="announcementDraft.body"
                                    rows="5"
                                    class="mt-1 block w-full rounded-md border-gray-300 bg-white text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                />
                            </div>
                            <button
                                type="button"
                                class="inline-flex items-center rounded-md border border-gray-400 bg-white px-3 py-1.5 text-sm font-medium text-gray-900 hover:bg-gray-100 focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                                @click="copyText(`${announcementDraft.title}\n\n${announcementDraft.body}`, 'announcement')"
                            >
                                {{ copiedKey === 'announcement' ? 'Copiado' : 'Copiar borrador' }}
                            </button>
                        </div>
                    </div>

                    <div v-if="messageKind === 'summons' && workspace.canDraftSummons" class="space-y-4">
                        <form class="space-y-4" @submit.prevent="generateSummons">
                            <div>
                                <label for="sum-reason" class="block text-sm font-medium text-gray-900">Motivo de la citación</label>
                                <select
                                    id="sum-reason"
                                    v-model="summonsForm.reason_category"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option value="academic">Rendimiento académico</option>
                                    <option value="attendance">Seguimiento de asistencia</option>
                                    <option value="conduct">Convivencia y conducta</option>
                                    <option value="administrative">Asunto administrativo</option>
                                    <option value="other">Otro motivo institucional</option>
                                </select>
                            </div>

                            <div>
                                <label for="sum-points" class="block text-sm font-medium text-gray-900">Puntos clave a tratar (sin datos médicos)</label>
                                <textarea
                                    id="sum-points"
                                    v-model="summonsForm.key_points"
                                    rows="3"
                                    maxlength="500"
                                    required
                                    placeholder="Ej. Conversar sobre estrategias de acompañamiento y puntualidad en el primer lapso."
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                />
                            </div>

                            <button
                                type="submit"
                                :disabled="busy || !workspace.enabled"
                                class="inline-flex items-center rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-indigo-800 focus:outline-hidden focus:ring-2 focus:ring-indigo-700 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {{ busy ? 'Redactando borrador…' : 'Generar detalle de citación' }}
                            </button>
                        </form>

                        <div v-if="summonsDraft.detail" class="space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/40 p-4">
                            <p class="text-xs font-semibold text-amber-950">{{ summonsDraft.notice }}</p>
                            <div>
                                <label for="sum-draft-detail" class="block text-sm font-medium text-gray-900">Detalle editable (máximo 500 caracteres)</label>
                                <textarea
                                    id="sum-draft-detail"
                                    v-model="summonsDraft.detail"
                                    rows="4"
                                    maxlength="500"
                                    class="mt-1 block w-full rounded-md border-gray-300 bg-white text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                />
                            </div>
                            <button
                                type="button"
                                class="inline-flex items-center rounded-md border border-gray-400 bg-white px-3 py-1.5 text-sm font-medium text-gray-900 hover:bg-gray-100 focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                                @click="copyText(summonsDraft.detail, 'summons')"
                            >
                                {{ copiedKey === 'summons' ? 'Copiado' : 'Copiar borrador' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Tab 4: Resumen de sección -->
                <div
                    v-show="activeTab === 'risk'"
                    id="ai-panel-risk"
                    role="tabpanel"
                    aria-labelledby="ai-tab-risk"
                    class="p-5"
                >
                    <h2 class="text-base font-semibold text-gray-900">Resumen pedagógico de sección (datos agregados anónimos)</h2>
                    <p class="mt-1 text-sm text-gray-700">
                        Analiza indicadores agregados de rendimiento y asistencia de la sección sin enviar nombres ni identificaciones de estudiantes.
                    </p>

                    <p v-if="!workspace.activeYearId" class="mt-4 text-sm text-gray-700">
                        No hay un año escolar activo en este plantel.
                    </p>
                    <p v-else-if="workspace.riskSections.length === 0" class="mt-4 text-sm text-gray-700">
                        No tienes secciones asignadas en el año escolar activo.
                    </p>

                    <form v-else class="mt-4 space-y-4" @submit.prevent="generateRiskSummary">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="risk-section" class="block text-sm font-medium text-gray-900">Sección</label>
                                <select
                                    id="risk-section"
                                    v-model="riskForm.section_id"
                                    required
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option v-for="section in workspace.riskSections" :key="section.id" :value="section.id">
                                        {{ section.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label for="risk-term" class="block text-sm font-medium text-gray-900">Lapso (opcional)</label>
                                <select
                                    id="risk-term"
                                    v-model="riskForm.term"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                                >
                                    <option value="">Acumulado del año escolar</option>
                                    <option value="1">1.º lapso</option>
                                    <option value="2">2.º lapso</option>
                                    <option value="3">3.º lapso</option>
                                </select>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="busy || !workspace.enabled"
                            class="inline-flex items-center rounded-md bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-indigo-800 focus:outline-hidden focus:ring-2 focus:ring-indigo-700 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ busy ? 'Analizando indicadores…' : 'Generar resumen de sección' }}
                        </button>
                    </form>

                    <div v-if="riskDraft.summary" class="mt-6 space-y-4 rounded-lg border border-indigo-200 bg-indigo-50/40 p-4">
                        <p class="text-xs font-semibold text-amber-950">{{ riskDraft.notice }}</p>

                        <dl v-if="riskDraft.metrics" class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <div class="rounded-md bg-white p-3">
                                <dt class="text-xs text-gray-600">Matrícula activa</dt>
                                <dd class="mt-1 text-base font-semibold text-gray-900">{{ riskDraft.metrics.studentCount }}</dd>
                            </div>
                            <div class="rounded-md bg-white p-3">
                                <dt class="text-xs text-gray-600">Evaluados</dt>
                                <dd class="mt-1 text-base font-semibold text-gray-900">{{ riskDraft.metrics.evaluatedCount }}</dd>
                            </div>
                            <div class="rounded-md bg-white p-3">
                                <dt class="text-xs text-gray-600">En riesgo académico</dt>
                                <dd class="mt-1 text-base font-semibold text-gray-900">{{ riskDraft.metrics.failingCount }}</dd>
                            </div>
                            <div class="rounded-md bg-white p-3">
                                <dt class="text-xs text-gray-600">En riesgo por asistencia</dt>
                                <dd class="mt-1 text-base font-semibold text-gray-900">{{ riskDraft.metrics.attendanceAtRiskCount }}</dd>
                            </div>
                        </dl>

                        <div>
                            <label for="risk-draft-summary" class="block text-sm font-medium text-gray-900">Resumen narrativo editable</label>
                            <textarea
                                id="risk-draft-summary"
                                v-model="riskDraft.summary"
                                rows="5"
                                class="mt-1 block w-full rounded-md border-gray-300 bg-white text-sm text-gray-900 shadow-xs focus:border-indigo-700 focus:ring-indigo-700"
                            />
                        </div>

                        <button
                            type="button"
                            class="inline-flex items-center rounded-md border border-gray-400 bg-white px-3 py-1.5 text-sm font-medium text-gray-900 hover:bg-gray-100 focus:outline-hidden focus:ring-2 focus:ring-indigo-700"
                            @click="copyText(riskDraft.summary, 'risk')"
                        >
                            {{ copiedKey === 'risk' ? 'Copiado' : 'Copiar resumen' }}
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
