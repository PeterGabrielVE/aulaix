<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CorrectionForm from './Partials/CorrectionForm.vue';
import { Head, Link } from '@inertiajs/vue3';
import { day, statusLabels } from '../Students/Partials/labels.js';

defineProps({
    students: { type: Array, required: true },
    corrections: { type: Array, required: true },
    pendingSummonsTotal: { type: Number, default: 0 },
    pendingCorrectionsTotal: { type: Number, default: 0 },
});
</script>

<template>
    <Head title="Mis representados" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold leading-tight text-gray-800">Mis representados</h1>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6">
                <div
                    v-if="pendingSummonsTotal > 0"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950"
                >
                    <span>
                        {{ pendingSummonsTotal === 1 ? 'Tienes 1 citación pendiente de confirmación.' : `Tienes ${pendingSummonsTotal} citaciones pendientes de confirmación.` }}
                    </span>
                    <Link
                        :href="route('summons.index')"
                        class="font-medium text-indigo-800 underline hover:text-indigo-950 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                    >
                        Ver citaciones
                    </Link>
                </div>

                <section aria-labelledby="lista-representados" class="bg-white shadow-sm sm:rounded-lg">
                    <h2 id="lista-representados" class="sr-only">Estudiantes representados</h2>
                    <ul class="divide-y divide-gray-100">
                        <li v-for="student in students" :key="student.id">
                            <Link
                                :href="route('my-students.show', student.id)"
                                class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600 sm:px-6"
                            >
                                <span class="min-w-0">
                                    <span class="block font-medium text-gray-900">{{ student.fullName }}</span>
                                    <span class="block text-sm text-gray-700">
                                        {{ student.identification }}
                                        <span v-if="student.sectionLabel"> · {{ student.sectionLabel }}</span>
                                    </span>
                                </span>

                                <span class="flex flex-wrap items-center gap-2">
                                    <span
                                        v-if="student.attendanceAtRisk"
                                        class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-900"
                                    >
                                        Asistencia &lt; 75 %
                                    </span>
                                    <span
                                        v-if="student.pendingSummonsCount > 0"
                                        class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-900"
                                    >
                                        {{ student.pendingSummonsCount === 1 ? '1 citación' : `${student.pendingSummonsCount} citaciones` }}
                                    </span>
                                    <span
                                        v-if="student.validDocumentsCount > 0"
                                        class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-900"
                                    >
                                        {{ student.validDocumentsCount === 1 ? '1 documento' : `${student.validDocumentsCount} documentos` }}
                                    </span>
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="student.status === 'active' ? 'bg-emerald-100 text-emerald-900' : 'bg-gray-200 text-gray-800'"
                                    >
                                        {{ statusLabels[student.status] ?? student.status }}
                                    </span>
                                </span>
                            </Link>
                        </li>
                        <li v-if="!students.length" class="px-4 py-6 text-sm text-gray-700 sm:px-6">
                            No tienes estudiantes registrados en este plantel.
                        </li>
                    </ul>
                </section>

                <section aria-labelledby="corregir-datos" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 id="corregir-datos" class="mb-1 text-lg font-medium text-gray-900">¿Cambiaron tus datos?</h2>
                    <p class="mb-4 text-sm text-gray-700">Por ejemplo, tu teléfono o tu dirección.</p>
                    <CorrectionForm />
                </section>

                <section v-if="corrections.length" aria-labelledby="mis-correcciones" class="bg-white p-4 shadow-sm sm:rounded-lg sm:p-6">
                    <h2 id="mis-correcciones" class="mb-4 text-lg font-medium text-gray-900">Mis solicitudes de corrección</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        <li v-for="correction in corrections" :key="correction.id" class="space-y-1 py-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-gray-700">
                                    {{ day(correction.submittedOn) }}<span v-if="correction.studentName"> · {{ correction.studentName }}</span>
                                </span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="correction.status === 'pending' ? 'bg-yellow-100 text-yellow-900' : 'bg-green-100 text-green-900'"
                                >
                                    {{ correction.status === 'pending' ? 'Pendiente' : 'Atendida' }}
                                </span>
                            </div>
                            <p class="whitespace-pre-line text-gray-800">{{ correction.text }}</p>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
