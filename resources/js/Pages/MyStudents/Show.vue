<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CorrectionForm from './Partials/CorrectionForm.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { day, identificationLabels, relationshipLabels, sexLabels, statusLabels } from '../Students/Partials/labels.js';

const props = defineProps({
    student: { type: Object, required: true },
    enrolledYears: { type: Array, default: () => [] },
    selectedYearId: { type: Number, default: null },
    selectedYearName: { type: String, default: null },
    selectedYearStatus: { type: String, default: null },
    placement: { type: Object, default: null },
    academics: { type: Object, default: null },
    attendance: { type: Object, default: null },
    documents: { type: Array, default: () => [] },
    summons: { type: Array, default: () => [] },
    summonsUrl: { type: String, default: null },
    billingUrl: { type: String, default: null },
});

const changeYear = (event) => {
    const yearId = Number(event.target.value);
    if (!yearId) return;

    router.get(route('my-students.show', props.student.id), { school_year_id: yearId }, { preserveScroll: true });
};

const yearStatusLabels = {
    active: 'Activo',
    closed: 'Cerrado',
    planned: 'Planificado',
};

const pendingStandingLabels = {
    in_progress: 'En curso',
    awaiting_revision: 'Pendiente de revisión',
    approved: 'Aprobada',
    failed: 'Reprobada',
};

const summonsBadgeClass = (status) => {
    if (status === 'pending') return 'bg-amber-100 text-amber-900';
    if (status === 'confirmed') return 'bg-indigo-100 text-indigo-900';
    if (status === 'attended') return 'bg-emerald-100 text-emerald-900';
    if (status === 'no_show') return 'bg-red-100 text-red-900';

    return 'bg-gray-200 text-gray-800';
};

const formatDateTime = (iso) => {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return iso;

    return date.toLocaleString('es-VE', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatPercent = (value) => (value === null || value === undefined ? '—' : `${Number(value).toFixed(1)} %`);
</script>

<template>
    <Head :title="`${student.givenNames} ${student.familyNames}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold leading-tight text-gray-800">
                        {{ student.givenNames }} {{ student.familyNames }}
                    </h1>
                    <p v-if="placement" class="mt-0.5 text-sm text-gray-700">
                        {{ placement.sectionLabel }}<span v-if="selectedYearName"> · Año escolar {{ selectedYearName }}</span>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <Link
                        v-if="billingUrl"
                        :href="billingUrl"
                        class="rounded-md bg-indigo-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                    >
                        Estado de cuenta y pagos
                    </Link>
                    <Link
                        :href="route('my-students.index')"
                        class="text-sm font-medium text-indigo-700 underline hover:text-indigo-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                    >
                        Volver a mis representados
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6">
                <!-- School year selector & historical notices -->
                <div class="flex flex-wrap items-center justify-between gap-4 rounded-lg bg-white p-4 shadow-sm sm:px-6">
                    <div class="flex flex-wrap items-center gap-3">
                        <label v-if="enrolledYears.length" for="portal-school-year" class="text-sm font-medium text-gray-800">
                            Año escolar
                        </label>
                        <select
                            v-if="enrolledYears.length"
                            id="portal-school-year"
                            :value="selectedYearId"
                            class="rounded-md border-gray-300 text-sm text-gray-900 shadow-xs focus:border-indigo-500 focus:ring-indigo-500"
                            @change="changeYear"
                        >
                            <option v-for="year in enrolledYears" :key="year.id" :value="year.id">
                                {{ year.name }} ({{ yearStatusLabels[year.status] ?? year.status }})
                            </option>
                        </select>
                        <p v-else class="text-sm text-gray-700">
                            Este estudiante aún no tiene inscripciones registradas en el plantel.
                        </p>
                    </div>

                    <nav aria-label="Secciones del portal" class="flex flex-wrap gap-3 text-sm font-medium text-indigo-700">
                        <a href="#calificaciones" class="underline hover:text-indigo-900">Calificaciones</a>
                        <a href="#asistencia" class="underline hover:text-indigo-900">Asistencia</a>
                        <a href="#documentos" class="underline hover:text-indigo-900">Documentos</a>
                        <a href="#citaciones" class="underline hover:text-indigo-900">Citaciones</a>
                        <a href="#datos" class="underline hover:text-indigo-900">Datos</a>
                    </nav>
                </div>

                <p
                    v-if="student.status === 'withdrawn'"
                    class="rounded-lg border border-gray-300 bg-gray-100 p-3 text-sm text-gray-800"
                >
                    Estudiante retirado: puedes consultar el historial académico y los documentos vigentes de los años cursados.
                </p>

                <p
                    v-else-if="selectedYearStatus === 'closed'"
                    class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-950"
                >
                    Consulta histórica del año escolar {{ selectedYearName }} (cerrado).
                </p>

                <!-- 1. Calificaciones -->
                <section id="calificaciones" aria-labelledby="sec-calificaciones" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 id="sec-calificaciones" class="text-lg font-semibold text-gray-900">Calificaciones</h2>

                    <p v-if="!academics" class="mt-3 text-sm text-gray-700">
                        No hay calificaciones registradas para el año escolar seleccionado.
                    </p>

                    <!-- Media General -->
                    <div v-else-if="academics.level === 'media_general'" class="mt-4 space-y-4">
                        <p
                            v-if="!academics.canShowFinal"
                            class="rounded-md bg-blue-50 p-3 text-sm text-blue-950"
                        >
                            Los lapsos abiertos muestran calificaciones parciales <strong>en curso</strong>. La definitiva anual se mostrará al cerrar los tres lapsos.
                        </p>

                        <div
                            v-if="academics.mediaSubjects?.length"
                            class="overflow-x-auto focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                            tabindex="0"
                            role="region"
                            aria-label="Tabla de calificaciones por materia"
                        >
                            <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                                <caption class="sr-only">Calificaciones por materia de Media General</caption>
                                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-700">
                                    <tr>
                                        <th scope="col" class="px-3 py-2">Materia</th>
                                        <th scope="col" class="px-3 py-2">Lapso 1</th>
                                        <th scope="col" class="px-3 py-2">Lapso 2</th>
                                        <th scope="col" class="px-3 py-2">Lapso 3</th>
                                        <th v-if="academics.canShowFinal" scope="col" class="px-3 py-2">Definitiva</th>
                                        <th v-if="academics.canShowFinal" scope="col" class="px-3 py-2">Revisión</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="subject in academics.mediaSubjects" :key="subject.subjectId" class="align-top">
                                        <td class="px-3 py-3 font-medium text-gray-900">
                                            <div>{{ subject.subjectName }}</div>
                                            <details
                                                v-if="Object.values(subject.terms).some((t) => t.activities?.length)"
                                                class="mt-1 text-xs font-normal text-gray-700"
                                            >
                                                <summary class="cursor-pointer text-indigo-700 underline">Ver actividades evaluadas</summary>
                                                <div class="mt-2 space-y-2">
                                                    <div
                                                        v-for="termNum in [1, 2, 3]"
                                                        :key="termNum"
                                                    >
                                                        <template v-if="subject.terms[termNum]?.activities?.length">
                                                            <p class="font-semibold text-gray-800">
                                                                Lapso {{ termNum }}
                                                                <span v-if="subject.terms[termNum].inProgress"> (en curso)</span>
                                                            </p>
                                                            <ul class="mt-1 space-y-0.5 pl-3">
                                                                <li v-for="(act, idx) in subject.terms[termNum].activities" :key="idx">
                                                                    {{ act.name }} ({{ act.weight }} %): <strong>{{ act.display }}</strong>
                                                                </li>
                                                            </ul>
                                                        </template>
                                                    </div>
                                                </div>
                                            </details>
                                        </td>
                                        <td v-for="termNum in [1, 2, 3]" :key="termNum" class="px-3 py-3 text-gray-800">
                                            <span class="block font-medium">{{ subject.terms[termNum]?.average ?? '—' }}</span>
                                            <span
                                                v-if="subject.terms[termNum]?.inProgress"
                                                class="mt-0.5 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"
                                            >
                                                En curso
                                            </span>
                                        </td>
                                        <td v-if="academics.canShowFinal" class="px-3 py-3 font-semibold text-gray-900">
                                            {{ subject.finalAfterRevision ?? subject.finalScore ?? '—' }}
                                        </td>
                                        <td v-if="academics.canShowFinal" class="px-3 py-3 text-gray-800">
                                            {{ subject.revision ?? '—' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <p v-else class="text-sm text-gray-700">Aún no hay materias con plan de evaluación en este período.</p>

                        <!-- Materias pendientes -->
                        <div v-if="academics.pendings?.length" class="border-t border-gray-100 pt-4">
                            <h3 class="text-base font-medium text-gray-900">Materias pendientes</h3>
                            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                                <li v-for="(pending, idx) in academics.pendings" :key="idx" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span class="text-gray-900">
                                        <strong>{{ pending.subjectName }}</strong> ({{ pending.originGrade }}, {{ pending.originSchoolYear }})
                                    </span>
                                    <span class="text-gray-700">
                                        {{ pendingStandingLabels[pending.standing] ?? pending.standing }}
                                        <span v-if="pending.score"> · Nota: <strong>{{ pending.score }}</strong></span>
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Primaria -->
                    <div v-else-if="academics.level === 'primaria' && academics.primary" class="mt-4 space-y-3">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <article
                                v-for="termNum in [1, 2, 3]"
                                :key="termNum"
                                class="rounded-lg border border-gray-200 p-3 text-sm"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="font-medium text-gray-900">Lapso {{ termNum }}</h3>
                                    <span
                                        v-if="academics.primary.terms[termNum]?.inProgress"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"
                                    >
                                        En curso
                                    </span>
                                </div>
                                <p class="mt-2 text-2xl font-bold text-indigo-900">
                                    {{ academics.primary.terms[termNum]?.literal ?? '—' }}
                                </p>
                                <p class="mt-1 whitespace-pre-line text-gray-700">
                                    {{ academics.primary.terms[termNum]?.description || 'Sin observación registrada.' }}
                                </p>
                            </article>
                        </div>

                        <article
                            v-if="academics.canShowFinal && academics.primary.final"
                            class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm"
                        >
                            <h3 class="font-semibold text-emerald-950">Resultado final de Primaria</h3>
                            <p class="mt-1 text-lg font-bold text-emerald-950">
                                Literal final: {{ academics.primary.final.literal ?? '—' }}
                            </p>
                            <p v-if="academics.primary.final.description" class="mt-1 whitespace-pre-line text-emerald-900">
                                {{ academics.primary.final.description }}
                            </p>
                        </article>
                    </div>

                    <!-- Inicial -->
                    <div v-else-if="academics.level === 'inicial' && academics.initial" class="mt-4 space-y-3">
                        <article
                            v-for="termNum in [1, 2, 3]"
                            :key="termNum"
                            class="rounded-lg border border-gray-200 p-4 text-sm"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-medium text-gray-900">Informe del lapso {{ termNum }}</h3>
                                <span
                                    v-if="academics.initial.terms[termNum]?.inProgress"
                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"
                                >
                                    En curso
                                </span>
                            </div>
                            <p class="mt-2 whitespace-pre-line text-gray-800">
                                {{ academics.initial.terms[termNum]?.description || 'Informe aún no registrado.' }}
                            </p>
                        </article>
                    </div>
                </section>

                <!-- 2. Asistencia -->
                <section id="asistencia" aria-labelledby="sec-asistencia" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 id="sec-asistencia" class="text-lg font-semibold text-gray-900">Asistencia</h2>

                    <p v-if="!attendance || attendance.annual.total === 0" class="mt-3 text-sm text-gray-700">
                        Aún no hay registros de asistencia para este año escolar.
                    </p>

                    <div v-else class="mt-4 space-y-4">
                        <div
                            v-if="attendance.atRisk"
                            role="status"
                            class="rounded-md border border-red-200 bg-red-50 p-3 text-sm font-medium text-red-950"
                        >
                            Alerta de asistencia: el porcentaje efectivo está por debajo del 75 % mínimo requerido (art. 109 LOE).
                        </div>

                        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
                            <div class="rounded-md bg-gray-50 p-3">
                                <dt class="text-xs text-gray-700">Efectiva</dt>
                                <dd class="mt-1 text-lg font-bold text-gray-900">{{ formatPercent(attendance.annual.percentage) }}</dd>
                            </div>
                            <div class="rounded-md bg-gray-50 p-3">
                                <dt class="text-xs text-gray-700">Sesiones</dt>
                                <dd class="mt-1 text-lg font-semibold text-gray-900">{{ attendance.annual.total }}</dd>
                            </div>
                            <div class="rounded-md bg-gray-50 p-3">
                                <dt class="text-xs text-gray-700">Presentes</dt>
                                <dd class="mt-1 text-lg font-semibold text-gray-900">{{ attendance.annual.present }}</dd>
                            </div>
                            <div class="rounded-md bg-gray-50 p-3">
                                <dt class="text-xs text-gray-700">Retardos</dt>
                                <dd class="mt-1 text-lg font-semibold text-gray-900">{{ attendance.annual.late }}</dd>
                            </div>
                            <div class="rounded-md bg-gray-50 p-3">
                                <dt class="text-xs text-gray-700">Injustificadas</dt>
                                <dd class="mt-1 text-lg font-semibold text-gray-900">{{ attendance.annual.absent }}</dd>
                            </div>
                            <div class="rounded-md bg-gray-50 p-3">
                                <dt class="text-xs text-gray-700">Justificadas</dt>
                                <dd class="mt-1 text-lg font-semibold text-gray-900">{{ attendance.annual.justified }}</dd>
                            </div>
                        </dl>

                        <div v-if="attendance.terms?.length" class="grid gap-3 sm:grid-cols-3">
                            <div v-for="term in attendance.terms" :key="term.term" class="rounded-md border border-gray-200 p-3 text-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-medium text-gray-900">Lapso {{ term.term }}</span>
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="term.isAtRisk ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'"
                                    >
                                        {{ formatPercent(term.percentage) }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-gray-700">
                                    {{ term.present }} presentes · {{ term.late }} retardos · {{ term.absent }} injustificadas · {{ term.justified }} justificadas
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="attendance.bySubject?.length"
                            class="overflow-x-auto focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                            tabindex="0"
                            role="region"
                            aria-label="Tabla de asistencia por materia"
                        >
                            <h3 class="mb-2 text-base font-medium text-gray-900">Asistencia por materia</h3>
                            <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                                <caption class="sr-only">Asistencia por materia</caption>
                                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-700">
                                    <tr>
                                        <th scope="col" class="px-3 py-2">Materia</th>
                                        <th scope="col" class="px-3 py-2">Sesiones</th>
                                        <th scope="col" class="px-3 py-2">Injustificadas</th>
                                        <th scope="col" class="px-3 py-2">Justificadas</th>
                                        <th scope="col" class="px-3 py-2">Efectiva</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="row in attendance.bySubject" :key="row.subjectId">
                                        <td class="px-3 py-2 font-medium text-gray-900">{{ row.subjectName }}</td>
                                        <td class="px-3 py-2 text-gray-800">{{ row.total }}</td>
                                        <td class="px-3 py-2 text-gray-800">{{ row.absent }}</td>
                                        <td class="px-3 py-2 text-gray-800">{{ row.justified }}</td>
                                        <td class="px-3 py-2">
                                            <span
                                                class="rounded-full px-2 py-0.5 text-xs font-medium"
                                                :class="row.isAtRisk ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'"
                                            >
                                                {{ formatPercent(row.percentage) }}
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-if="attendance.recentIncidents?.length">
                            <h3 class="mb-2 text-base font-medium text-gray-900">Inasistencias y retardos recientes</h3>
                            <ul class="divide-y divide-gray-100 text-sm">
                                <li v-for="(inc, idx) in attendance.recentIncidents" :key="idx" class="py-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-medium text-gray-900">
                                            {{ day(inc.occurredOn) }} · Lapso {{ inc.term }}<span v-if="inc.subjectName"> · {{ inc.subjectName }}</span>
                                        </span>
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-800">
                                            {{ inc.statusLabel }}
                                        </span>
                                    </div>
                                    <p v-if="inc.note" class="mt-0.5 text-xs text-gray-700">{{ inc.note }}</p>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- 3. Documentos vigentes -->
                <section id="documentos" aria-labelledby="sec-documentos" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 id="sec-documentos" class="text-lg font-semibold text-gray-900">Documentos oficiales vigentes</h2>

                    <p v-if="!documents.length" class="mt-3 text-sm text-gray-700">
                        No hay boletas ni constancias vigentes emitidas para este período.
                    </p>

                    <ul v-else class="mt-3 divide-y divide-gray-100 text-sm">
                        <li
                            v-for="doc in documents"
                            :key="doc.id"
                            class="flex flex-wrap items-center justify-between gap-3 py-3"
                        >
                            <div>
                                <p class="font-medium text-gray-900">{{ doc.kindLabel }} · {{ doc.periodLabel }}</p>
                                <p class="text-xs text-gray-700">
                                    Emitido: {{ doc.issuedAt }}<span v-if="doc.expiresAt"> · Vigente hasta: {{ doc.expiresAt }}</span>
                                </p>
                            </div>
                            <a
                                :href="doc.downloadUrl"
                                class="inline-flex items-center rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
                            >
                                Descargar PDF
                            </a>
                        </li>
                    </ul>
                </section>

                <!-- 4. Citaciones -->
                <section id="citaciones" aria-labelledby="sec-citaciones" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="sec-citaciones" class="text-lg font-semibold text-gray-900">Citaciones</h2>
                        <Link
                            :href="summonsUrl ?? route('summons.index')"
                            class="text-sm font-medium text-indigo-700 underline hover:text-indigo-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                        >
                            Ir a Citaciones
                        </Link>
                    </div>

                    <p v-if="!summons.length" class="mt-3 text-sm text-gray-700">
                        No hay citaciones registradas para este estudiante.
                    </p>

                    <ul v-else class="mt-3 divide-y divide-gray-100 text-sm">
                        <li v-for="item in summons" :key="item.id" class="space-y-1 py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium text-gray-900">
                                    {{ formatDateTime(item.scheduledAt) }} · {{ item.location }}
                                </span>
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="summonsBadgeClass(item.status)">
                                    {{ item.statusLabel }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-700">Motivo: {{ item.reasonLabel }} · Convocada por {{ item.createdByName }}</p>
                            <p class="text-gray-800">{{ item.detail }}</p>
                            <p v-if="item.rescheduleRequestNote" class="text-xs text-amber-900">
                                Reprogramación solicitada: {{ item.rescheduleRequestNote }}
                            </p>
                            <p v-if="item.outcomeNotes" class="text-xs text-gray-700">Acuerdos: {{ item.outcomeNotes }}</p>
                            <p v-if="item.cancelReason" class="text-xs text-gray-700">Cancelación: {{ item.cancelReason }}</p>
                        </li>
                    </ul>
                </section>

                <!-- 5. Datos básicos (sin datos de salud ni teléfonos privados de terceros) -->
                <section id="datos" aria-labelledby="sec-datos" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 id="sec-datos" class="mb-4 text-lg font-semibold text-gray-900">Datos del estudiante</h2>
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-gray-700">{{ identificationLabels[student.identificationType] }}</dt>
                            <dd class="font-medium text-gray-900">{{ student.identification }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-700">Fecha de nacimiento</dt>
                            <dd class="font-medium text-gray-900">{{ day(student.birthDate) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-700">Sexo</dt>
                            <dd class="font-medium text-gray-900">{{ sexLabels[student.sex] }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-700">Estado</dt>
                            <dd class="font-medium text-gray-900">{{ statusLabels[student.status] }}</dd>
                        </div>
                        <div v-if="student.address">
                            <dt class="text-gray-700">Dirección</dt>
                            <dd class="font-medium text-gray-900">{{ student.address }}</dd>
                        </div>
                        <div v-if="student.emergencyPhone">
                            <dt class="text-gray-700">Teléfono de emergencia</dt>
                            <dd class="font-medium text-gray-900">{{ student.emergencyPhone }}</dd>
                        </div>
                    </dl>

                    <div class="mt-6 border-t border-gray-100 pt-4">
                        <h3 class="mb-2 text-base font-medium text-gray-900">Representantes vinculados</h3>
                        <ul class="space-y-1 text-sm text-gray-800">
                            <li v-for="(guardian, index) in student.guardians" :key="index">
                                {{ guardian.name }} · {{ relationshipLabels[guardian.relationship] }}<span v-if="guardian.isLegal"> · representante legal</span>
                            </li>
                        </ul>
                    </div>

                    <div class="mt-6 border-t border-gray-100 pt-4">
                        <h3 class="mb-1 text-base font-medium text-gray-900">¿Algún dato está mal?</h3>
                        <p class="mb-4 text-sm text-gray-700">Cuéntale al plantel qué hay que corregir; lo revisará la administración.</p>
                        <CorrectionForm :student-id="student.id" />
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
