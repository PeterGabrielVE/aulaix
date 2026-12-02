<script setup>
import { Link } from '@inertiajs/vue3';

// A guardian's own students, alerts and open requests (SPEC-013 NAV-R08, SPEC-020 POR-R06).
defineProps({
    represented: { type: Object, required: true },
});
</script>

<template>
    <section aria-labelledby="mis-representados" class="bg-white p-4 shadow-xs sm:rounded-lg sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="mis-representados" class="text-lg font-medium text-gray-900">Mis representados</h2>
            <Link
                v-if="represented.students.length"
                :href="route('my-students.index')"
                class="text-sm font-medium text-indigo-700 underline hover:text-indigo-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
            >
                Ver portal completo
            </Link>
        </div>

        <p v-if="!represented.students.length" class="mt-2 text-sm text-gray-700">Aún no tienes representados en este plantel.</p>

        <ul v-else class="mt-3 divide-y divide-gray-100 text-sm">
            <li v-for="student in represented.students" :key="student.id">
                <Link
                    :href="student.href"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-md px-2 py-3 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                >
                    <span>
                        <span class="block font-medium text-gray-900">{{ student.name }}</span>
                        <span v-if="student.sectionLabel" class="block text-xs text-gray-700">{{ student.sectionLabel }}</span>
                    </span>
                    <span class="flex flex-wrap items-center gap-1.5">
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
                            {{ student.pendingSummonsCount === 1 ? '1 citación pendiente' : `${student.pendingSummonsCount} citaciones pendientes` }}
                        </span>
                        <span
                            v-if="student.validDocumentsCount > 0"
                            class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-900"
                        >
                            {{ student.validDocumentsCount === 1 ? '1 documento' : `${student.validDocumentsCount} documentos` }}
                        </span>
                    </span>
                </Link>
            </li>
        </ul>

        <div v-if="represented.pendingSummons > 0" class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-950">
            <span>
                {{ represented.pendingSummons === 1 ? 'Tienes 1 citación pendiente de respuesta.' : `Tienes ${represented.pendingSummons} citaciones pendientes de respuesta.` }}
            </span>
            <Link
                :href="route('summons.index')"
                class="font-medium text-indigo-800 underline hover:text-indigo-950 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
            >
                Ir a citaciones
            </Link>
        </div>

        <p v-if="represented.pendingCorrections" class="mt-3 text-sm text-amber-900">
            {{ represented.pendingCorrections === 1 ? 'Tienes 1 corrección sin atender.' : `Tienes ${represented.pendingCorrections} correcciones sin atender.` }}
        </p>
    </section>
</template>
