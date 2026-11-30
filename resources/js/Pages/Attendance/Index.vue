<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    board: { type: Object, required: true },
});

const flash = computed(() => usePage().props.flash?.success);
const schoolYearId = ref(props.board.schoolYearId ?? '');
const term = ref(props.board.selectedTerm ?? '');
const grade = ref(props.board.selectedGrade ?? '');
const sectionId = ref(props.board.selectedSectionId ?? '');
const onlyAtRisk = ref(props.board.onlyAtRisk);

const sheetSectionId = ref(props.board.accessibleSections[0]?.id ?? '');
const sheetSubjectId = ref('');
const sheetDate = ref(props.board.today);

const selectedSheetSection = computed(() =>
    props.board.accessibleSections.find((s) => String(s.id) === String(sheetSectionId.value)) ?? null
);

const availableGrades = computed(() => {
    const map = new Map();
    for (const section of props.board.accessibleSections) {
        if (!map.has(section.gradeCode)) {
            map.set(section.gradeCode, section.gradeName);
        }
    }
    return Array.from(map, ([code, name]) => ({ code, name }));
});

const applyFilters = () => {
    router.get(route('attendance.index'), {
        school_year_id: schoolYearId.value || undefined,
        term: term.value || undefined,
        grade: grade.value || undefined,
        section_id: sectionId.value || undefined,
        only_at_risk: onlyAtRisk.value ? 1 : undefined,
    }, { preserveState: true, replace: true });
};

const openSheet = () => {
    const sec = selectedSheetSection.value;
    if (!sec || !props.board.schoolYearId) {
        return;
    }

    const params = {
        school_year_id: props.board.schoolYearId,
        section_id: sec.id,
        occurred_on: sheetDate.value || props.board.today,
    };

    if (sec.mode === 'by_subject') {
        const subjectId = sheetSubjectId.value || sec.subjects[0]?.id;
        if (!subjectId) {
            return;
        }
        params.subject_id = subjectId;
    }

    router.get(route('attendance.sheet'), params);
};

const formatPercentage = (value) => (value === null ? '—' : `${Number(value).toFixed(1).replace('.', ',')}%`);
const selectClass = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm';
</script>

<template>
    <Head title="Asistencia" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold leading-tight text-gray-800">Asistencia de estudiantes</h1>
                    <p v-if="board.schoolYearName" class="text-sm text-gray-600">
                        Año escolar {{ board.schoolYearName }} · Umbral de alerta &lt; 75,0 % (Reglamento LOE)
                    </p>
                </div>
                <div class="flex gap-3 text-sm">
                    <span class="rounded-full bg-gray-100 px-3 py-1 font-medium text-gray-700">
                        Estudiantes: {{ board.totalStudents }}
                    </span>
                    <span
                        class="rounded-full px-3 py-1 font-medium"
                        :class="board.atRiskCount > 0 ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800'"
                    >
                        En riesgo: {{ board.atRiskCount }}
                    </span>
                </div>
            </div>
        </template>

        <div class="py-6">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <div v-if="flash" class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ flash }}
                </div>

                <!-- Acceso rápido al pase de lista -->
                <section v-if="board.schoolYearId && board.accessibleSections.length" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 class="mb-3 text-base font-semibold text-gray-900">Abrir planilla de pase de lista</h2>
                    <form class="grid gap-3 sm:grid-cols-4 sm:items-end" @submit.prevent="openSheet">
                        <div>
                            <InputLabel for="sheet_section" value="Sección" />
                            <select id="sheet_section" v-model="sheetSectionId" :class="selectClass" @change="sheetSubjectId = ''">
                                <option v-for="section in board.accessibleSections" :key="section.id" :value="section.id">
                                    {{ section.gradeName }} «{{ section.letter }}»
                                </option>
                            </select>
                        </div>

                        <div v-if="selectedSheetSection?.mode === 'by_subject'">
                            <InputLabel for="sheet_subject" value="Materia (Media General)" />
                            <select id="sheet_subject" v-model="sheetSubjectId" :class="selectClass">
                                <option v-for="subject in selectedSheetSection.subjects" :key="subject.id" :value="subject.id">
                                    {{ subject.name }}{{ subject.canRecord ? '' : ' (solo consulta)' }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <InputLabel for="sheet_date" value="Fecha" />
                            <TextInput id="sheet_date" v-model="sheetDate" type="date" :max="board.today" class="mt-1 block w-full" required />
                        </div>

                        <div>
                            <PrimaryButton type="submit" class="w-full justify-center">
                                Abrir pase de lista
                            </PrimaryButton>
                        </div>
                    </form>
                </section>

                <!-- Filtros y panel de alertas -->
                <section class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <h2 class="text-base font-semibold text-gray-900">Resumen y alertas de inasistencia</h2>
                        <form class="flex flex-wrap items-end gap-3" @submit.prevent="applyFilters">
                            <div>
                                <InputLabel for="filter_year" value="Año escolar" />
                                <select id="filter_year" v-model="schoolYearId" :class="selectClass" @change="applyFilters">
                                    <option v-for="year in board.schoolYears" :key="year.id" :value="year.id">
                                        {{ year.name }} ({{ year.status === 'active' ? 'Activo' : year.status === 'closed' ? 'Cerrado' : 'Planificado' }})
                                    </option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="filter_term" value="Lapso" />
                                <select id="filter_term" v-model="term" :class="selectClass" @change="applyFilters">
                                    <option value="">Acumulado anual</option>
                                    <option value="1">1.er lapso</option>
                                    <option value="2">2.º lapso</option>
                                    <option value="3">3.er lapso</option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="filter_grade" value="Grado" />
                                <select id="filter_grade" v-model="grade" :class="selectClass" @change="applyFilters">
                                    <option value="">Todos los grados</option>
                                    <option v-for="g in availableGrades" :key="g.code" :value="g.code">{{ g.name }}</option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="filter_section" value="Sección" />
                                <select id="filter_section" v-model="sectionId" :class="selectClass" @change="applyFilters">
                                    <option value="">Todas las secciones</option>
                                    <option v-for="section in board.accessibleSections" :key="section.id" :value="section.id">
                                        {{ section.gradeName }} «{{ section.letter }}»
                                    </option>
                                </select>
                            </div>
                            <label class="inline-flex items-center gap-2 pb-2 text-sm text-gray-700">
                                <input v-model="onlyAtRisk" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" @change="applyFilters" />
                                Solo en riesgo (&lt; 75 %)
                            </label>
                            <SecondaryButton type="submit">Filtrar</SecondaryButton>
                        </form>
                    </div>

                    <div v-if="board.rows.length === 0" class="rounded-md border border-dashed border-gray-300 p-6 text-center text-sm text-gray-600">
                        No hay estudiantes que coincidan con los filtros seleccionados.
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-600">
                                <tr>
                                    <th class="px-3 py-2">Estudiante</th>
                                    <th class="px-3 py-2">Sección</th>
                                    <th class="px-3 py-2 text-right">Sesiones</th>
                                    <th class="px-3 py-2 text-right">Pres.</th>
                                    <th class="px-3 py-2 text-right">Tard.</th>
                                    <th class="px-3 py-2 text-right">Injust.</th>
                                    <th class="px-3 py-2 text-right">Justif.</th>
                                    <th class="px-3 py-2 text-right">% Asist.</th>
                                    <th class="px-3 py-2">Estado</th>
                                    <th class="px-3 py-2 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                <tr v-for="row in board.rows" :key="row.studentId">
                                    <td class="px-3 py-2">
                                        <div class="font-medium text-gray-900">{{ row.fullName }}</div>
                                        <div class="text-xs text-gray-500">{{ row.identification }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-gray-700">{{ row.gradeName }} «{{ row.sectionLetter }}»</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ row.totalSessions }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ row.present }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ row.late }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums font-medium" :class="row.unjustifiedAbsences > 0 ? 'text-red-700' : 'text-gray-700'">
                                        {{ row.unjustifiedAbsences }}
                                    </td>
                                    <td class="px-3 py-2 text-right tabular-nums text-gray-700">{{ row.justifiedAbsences }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums font-semibold">
                                        {{ formatPercentage(row.effectivePercentage) }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <span
                                            v-if="row.atRisk"
                                            class="inline-flex rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800"
                                        >
                                            En riesgo
                                        </span>
                                        <span
                                            v-else-if="row.totalSessions > 0"
                                            class="inline-flex rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800"
                                        >
                                            Regular
                                        </span>
                                        <span v-else class="text-xs text-gray-500">Sin registros</span>
                                        <div v-if="row.atRiskSubjects.length" class="mt-1 flex flex-wrap gap-1">
                                            <span
                                                v-for="sub in row.atRiskSubjects"
                                                :key="sub.subjectId"
                                                class="inline-flex rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-900"
                                            >
                                                {{ sub.subjectName }} ({{ formatPercentage(sub.effectivePercentage) }})
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <Link
                                            :href="route('attendance.student', { student: row.studentId, school_year_id: board.schoolYearId })"
                                            class="font-medium text-indigo-700 hover:underline"
                                        >
                                            Ver historial
                                        </Link>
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
