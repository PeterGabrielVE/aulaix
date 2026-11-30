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
    sheet: { type: Object, required: true },
});

const flash = computed(() => usePage().props.flash?.success);
const selectedDate = ref(props.sheet.occurredOn);

const form = useForm({
    school_year_id: props.sheet.schoolYearId,
    section_id: props.sheet.sectionId,
    subject_id: props.sheet.subjectId,
    occurred_on: props.sheet.occurredOn,
    correction_reason: props.sheet.closedTermCorrectionReason ?? '',
    entries: props.sheet.rows.map((row) => ({
        student_id: row.studentId,
        fullName: row.fullName,
        identification: row.identification,
        status: row.status,
        note: row.note ?? '',
    })),
});

const statuses = [
    { value: 'present', short: 'P', label: 'Presente', activeClass: 'bg-green-700 text-white border-green-700' },
    { value: 'absent', short: 'A', label: 'Ausente', activeClass: 'bg-red-700 text-white border-red-700' },
    { value: 'late', short: 'T', label: 'Tardanza', activeClass: 'bg-amber-600 text-white border-amber-600' },
    { value: 'justified', short: 'J', label: 'Justificada', activeClass: 'bg-blue-700 text-white border-blue-700' },
];

const markAllPresent = () => {
    for (const entry of form.entries) {
        entry.status = 'present';
    }
};

const changeDate = () => {
    router.get(route('attendance.sheet'), {
        school_year_id: props.sheet.schoolYearId,
        section_id: props.sheet.sectionId,
        occurred_on: selectedDate.value,
        subject_id: props.sheet.subjectId || undefined,
    });
};

const submit = () => {
    form.transform((data) => ({
        school_year_id: data.school_year_id,
        section_id: data.section_id,
        subject_id: data.subject_id,
        occurred_on: data.occurred_on,
        correction_reason: data.correction_reason || null,
        entries: data.entries.map((entry) => ({
            student_id: entry.student_id,
            status: entry.status,
            note: entry.note.trim() === '' ? null : entry.note.trim(),
        })),
    })).post(route('attendance.record'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head :title="`Pase de lista — ${sheet.gradeName} ${sheet.sectionLetter}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold leading-tight text-gray-800">
                        Pase de lista — {{ sheet.gradeName }} «{{ sheet.sectionLetter }}»
                        <span v-if="sheet.subjectName">· {{ sheet.subjectName }}</span>
                    </h1>
                    <p class="text-sm text-gray-600">
                        Año escolar {{ sheet.schoolYearName }}
                        <span v-if="sheet.term">· {{ sheet.term }}.° lapso</span>
                        · Fecha {{ sheet.occurredOn }}
                        <span v-if="sheet.alreadyRecorded" class="ml-2 rounded bg-indigo-100 px-2 py-0.5 text-xs font-medium text-indigo-800">
                            Sesión registrada
                        </span>
                    </p>
                </div>
                <Link :href="route('attendance.index', { school_year_id: sheet.schoolYearId })" class="text-sm font-medium text-indigo-700 hover:underline">
                    Volver a Asistencia
                </Link>
            </div>
        </template>

        <div class="py-6">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <div v-if="flash" class="rounded-md bg-green-50 p-4 text-sm text-green-800" role="status">
                    {{ flash }}
                </div>

                <div v-if="sheet.readOnlyMessage" class="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                    {{ sheet.readOnlyMessage }}
                </div>

                <section class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div class="flex items-end gap-2">
                            <div>
                                <InputLabel for="sheet_occurred_on" value="Cambiar fecha" />
                                <TextInput id="sheet_occurred_on" v-model="selectedDate" type="date" class="mt-1 block" />
                            </div>
                            <SecondaryButton type="button" @click="changeDate">Ir a fecha</SecondaryButton>
                        </div>

                        <SecondaryButton v-if="sheet.canEdit && form.entries.length" type="button" @click="markAllPresent">
                            Marcar todos presentes
                        </SecondaryButton>
                    </div>

                    <div v-if="form.entries.length === 0" class="rounded-md border border-dashed border-gray-300 p-6 text-center text-sm text-gray-600">
                        No hay estudiantes con inscripción vigente en esta sección para la fecha {{ sheet.occurredOn }}.
                    </div>

                    <form v-else class="space-y-4" @submit.prevent="submit">
                        <div v-if="sheet.requiresCorrectionReason" class="rounded-md border border-amber-300 bg-amber-50 p-4">
                            <InputLabel for="correction_reason" value="Motivo de corrección en lapso cerrado (obligatorio y auditado)" />
                            <TextInput
                                id="correction_reason"
                                v-model="form.correction_reason"
                                class="mt-1 block w-full"
                                maxlength="300"
                                required
                                placeholder="Indica por qué se registra o modifica la asistencia de este lapso cerrado"
                            />
                            <InputError :message="form.errors.correction_reason" class="mt-1" />
                        </div>

                        <InputError :message="form.errors.occurred_on || form.errors.entries || form.errors.subject_id" />

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-600">
                                    <tr>
                                        <th class="px-3 py-2">Estudiante</th>
                                        <th class="px-3 py-2">Estado</th>
                                        <th class="px-3 py-2">Motivo / Observación</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 bg-white">
                                    <tr v-for="(entry, index) in form.entries" :key="entry.student_id">
                                        <td class="px-3 py-2">
                                            <div class="font-medium text-gray-900">{{ entry.fullName }}</div>
                                            <div class="text-xs text-gray-500">{{ entry.identification }}</div>
                                        </td>
                                        <td class="px-3 py-2">
                                            <div class="flex flex-wrap gap-1.5" role="group" :aria-label="`Asistencia de ${entry.fullName}`">
                                                <button
                                                    v-for="st in statuses"
                                                    :key="st.value"
                                                    type="button"
                                                    :disabled="!sheet.canEdit"
                                                    :aria-pressed="entry.status === st.value"
                                                    class="rounded-md border px-2.5 py-1.5 text-xs font-medium transition focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-60"
                                                    :class="entry.status === st.value ? st.activeClass : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
                                                    @click="entry.status = st.value"
                                                >
                                                    {{ st.label }}
                                                </button>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2">
                                            <label :for="`note_${index}`" class="sr-only">Observación de {{ entry.fullName }}</label>
                                            <TextInput
                                                :id="`note_${index}`"
                                                v-model="entry.note"
                                                class="block w-full text-sm"
                                                maxlength="300"
                                                :disabled="!sheet.canEdit"
                                                :required="entry.status === 'justified'"
                                                :placeholder="entry.status === 'justified' ? 'Motivo obligatorio (1-300 caracteres)' : 'Observación opcional'"
                                            />
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-if="sheet.canEdit" class="flex justify-end">
                            <PrimaryButton type="submit" :disabled="form.processing">
                                {{ sheet.alreadyRecorded ? 'Actualizar pase de lista' : 'Guardar pase de lista' }}
                            </PrimaryButton>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
