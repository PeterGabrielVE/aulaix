<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    history: { type: Object, required: true },
});

const flash = computed(() => usePage().props.flash?.success);
const schoolYearId = ref(props.history.schoolYearId ?? '');
const term = ref(props.history.selectedTerm ?? '');

const applyFilters = () => {
    router.get(route('attendance.student', props.history.studentId), {
        school_year_id: schoolYearId.value || undefined,
        term: term.value || undefined,
    }, { preserveState: true, replace: true });
};

const justifyingRecordId = ref(null);
const singleForm = useForm({ reason: '' });

const openSingleJustify = (recordId) => {
    justifyingRecordId.value = recordId;
    singleForm.reset();
    singleForm.clearErrors();
};

const submitSingleJustify = () => {
    singleForm.post(route('attendance.records.justify', justifyingRecordId.value), {
        preserveScroll: true,
        onSuccess: () => {
            justifyingRecordId.value = null;
            singleForm.reset();
        },
    });
};

const rangeForm = useForm({
    school_year_id: props.history.schoolYearId,
    from: '',
    to: '',
    reason: '',
});

const submitRange = () => {
    rangeForm.school_year_id = props.history.schoolYearId;
    rangeForm.post(route('attendance.students.justify-range', props.history.studentId), {
        preserveScroll: true,
        onSuccess: () => {
            rangeForm.reset('from', 'to', 'reason');
        },
    });
};

const formatPercentage = (value) => (value === null ? '—' : `${Number(value).toFixed(1).replace('.', ',')}%`);
const statusBadge = {
    present: 'bg-green-100 text-green-800',
    absent: 'bg-red-100 text-red-800',
    late: 'bg-amber-100 text-amber-800',
    justified: 'bg-blue-100 text-blue-800',
};
const selectClass = 'mt-1 block rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm';
</script>

<template>
    <Head :title="`Asistencia — ${history.studentFullName}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold leading-tight text-gray-800">
                        Historial de asistencia — {{ history.studentFullName }}
                    </h1>
                    <p class="text-sm text-gray-600">
                        {{ history.studentIdentification }}
                        <span v-if="history.schoolYearName">· Año escolar {{ history.schoolYearName }}</span>
                    </p>
                </div>
                <div class="flex gap-4 text-sm">
                    <Link :href="route('students.show', history.studentId)" class="font-medium text-indigo-700 hover:underline">
                        Ver ficha del estudiante
                    </Link>
                    <Link :href="route('attendance.index')" class="font-medium text-indigo-700 hover:underline">
                        Panel de Asistencia
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-6">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <div v-if="flash" class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ flash }}
                </div>

                <!-- Selector de año y resumen por lapso / anual -->
                <section class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <h2 class="text-base font-semibold text-gray-900">Resumen de asistencia</h2>
                        <div class="flex flex-wrap gap-3">
                            <div>
                                <InputLabel for="hist_year" value="Año escolar" />
                                <select id="hist_year" v-model="schoolYearId" :class="selectClass" @change="applyFilters">
                                    <option v-for="y in history.availableYears" :key="y.id" :value="y.id">
                                        {{ y.name }} ({{ y.status === 'active' ? 'Activo' : 'Cerrado' }})
                                    </option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="hist_term" value="Lapso" />
                                <select id="hist_term" v-model="term" :class="selectClass" @change="applyFilters">
                                    <option value="">Todos los lapsos</option>
                                    <option value="1">1.er lapso</option>
                                    <option value="2">2.º lapso</option>
                                    <option value="3">3.er lapso</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-4">
                        <div class="rounded-md border p-3" :class="history.annual.atRisk ? 'border-red-300 bg-red-50' : 'border-gray-200'">
                            <div class="text-xs font-medium uppercase text-gray-600">Acumulado anual</div>
                            <div class="mt-1 text-2xl font-bold text-gray-900">{{ formatPercentage(history.annual.effectivePercentage) }}</div>
                            <div class="mt-1 text-xs text-gray-700">
                                {{ history.annual.totalSessions }} sesiones · {{ history.annual.unjustifiedAbsences }} injust. · {{ history.annual.justifiedAbsences }} justif.
                            </div>
                            <span v-if="history.annual.atRisk" class="mt-1 inline-block rounded bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">
                                En riesgo (&lt; 75 %)
                            </span>
                        </div>

                        <div
                            v-for="t in [1, 2, 3]"
                            :key="t"
                            class="rounded-md border border-gray-200 p-3"
                        >
                            <div class="text-xs font-medium uppercase text-gray-600">{{ t }}.° lapso</div>
                            <template v-if="history.terms[t]">
                                <div class="mt-1 text-xl font-semibold text-gray-900">
                                    {{ formatPercentage(history.terms[t].effectivePercentage) }}
                                </div>
                                <div class="mt-1 text-xs text-gray-700">
                                    {{ history.terms[t].totalSessions }} ses. · {{ history.terms[t].unjustifiedAbsences }} injust. · {{ history.terms[t].justifiedAbsences }} justif.
                                </div>
                            </template>
                            <div v-else class="mt-2 text-sm text-gray-500">Sin registros</div>
                        </div>
                    </div>

                    <!-- Desglose por materia (Media General) -->
                    <div v-if="history.subjects.length" class="mt-5">
                        <h3 class="mb-2 text-sm font-semibold text-gray-800">Desglose por materia (Media General)</h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-600">
                                    <tr>
                                        <th class="px-3 py-2">Materia</th>
                                        <th class="px-3 py-2 text-right">Sesiones</th>
                                        <th class="px-3 py-2 text-right">Injust.</th>
                                        <th class="px-3 py-2 text-right">Justif.</th>
                                        <th class="px-3 py-2 text-right">% Asist.</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <tr v-for="sub in history.subjects" :key="sub.subjectId">
                                        <td class="px-3 py-2 font-medium text-gray-900">{{ sub.subjectName }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ sub.totalSessions }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ sub.unjustifiedAbsences }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ sub.justifiedAbsences }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums font-semibold" :class="sub.atRisk ? 'text-red-700' : 'text-gray-900'">
                                            {{ formatPercentage(sub.effectivePercentage) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- Justificación por rango de fechas (solo gestores en año activo) -->
                <section v-if="history.canJustify && history.schoolYearId" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 class="mb-3 text-base font-semibold text-gray-900">Justificar inasistencias por rango de fechas</h2>
                    <form class="grid gap-3 sm:grid-cols-4 sm:items-end" @submit.prevent="submitRange">
                        <div>
                            <InputLabel for="range_from" value="Desde" />
                            <TextInput id="range_from" v-model="rangeForm.from" type="date" class="mt-1 block w-full" required />
                            <InputError :message="rangeForm.errors.from" />
                        </div>
                        <div>
                            <InputLabel for="range_to" value="Hasta (máx. 31 días)" />
                            <TextInput id="range_to" v-model="rangeForm.to" type="date" class="mt-1 block w-full" required />
                            <InputError :message="rangeForm.errors.to" />
                        </div>
                        <div>
                            <InputLabel for="range_reason" value="Motivo de justificación" />
                            <TextInput id="range_reason" v-model="rangeForm.reason" class="mt-1 block w-full" maxlength="300" required />
                            <InputError :message="rangeForm.errors.reason" />
                        </div>
                        <div>
                            <PrimaryButton type="submit" :disabled="rangeForm.processing" class="w-full justify-center">
                                Aplicar justificación
                            </PrimaryButton>
                        </div>
                    </form>
                </section>

                <!-- Detalle cronológico -->
                <section class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 class="mb-3 text-base font-semibold text-gray-900">Detalle cronológico</h2>

                    <div v-if="history.records.length === 0" class="rounded-md border border-dashed border-gray-300 p-6 text-center text-sm text-gray-600">
                        Sin registros de asistencia para el período seleccionado.
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-600">
                                <tr>
                                    <th class="px-3 py-2">Fecha</th>
                                    <th class="px-3 py-2">Lapso</th>
                                    <th class="px-3 py-2">Sección / Materia</th>
                                    <th class="px-3 py-2">Estado</th>
                                    <th class="px-3 py-2">Motivo / Observación</th>
                                    <th class="px-3 py-2 text-right">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <tr v-for="rec in history.records" :key="rec.recordId">
                                    <td class="px-3 py-2 tabular-nums text-gray-900">{{ rec.occurredOn }}</td>
                                    <td class="px-3 py-2 text-gray-700">{{ rec.term }}.°</td>
                                    <td class="px-3 py-2 text-gray-700">
                                        {{ rec.sectionLabel }}<span v-if="rec.subjectName"> · {{ rec.subjectName }}</span>
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium" :class="statusBadge[rec.status]">
                                            {{ rec.statusLabel }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-gray-700">{{ rec.note ?? '—' }}</td>
                                    <td class="px-3 py-2 text-right">
                                        <template v-if="rec.canJustify">
                                            <form v-if="justifyingRecordId === rec.recordId" class="flex items-center justify-end gap-2" @submit.prevent="submitSingleJustify">
                                                <TextInput v-model="singleForm.reason" class="w-48 text-xs" maxlength="300" required placeholder="Motivo" />
                                                <PrimaryButton type="submit" :disabled="singleForm.processing">Guardar</PrimaryButton>
                                                <SecondaryButton type="button" @click="justifyingRecordId = null">Cancelar</SecondaryButton>
                                            </form>
                                            <button v-else type="button" class="text-xs font-medium text-indigo-700 hover:underline" @click="openSingleJustify(rec.recordId)">
                                                Justificar
                                            </button>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
