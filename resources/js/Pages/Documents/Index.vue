<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    documents: { type: Array, required: true },
    pagination: { type: Object, required: true },
    filters: { type: Object, required: true },
    schoolYears: { type: Array, required: true },
    kinds: { type: Array, required: true },
    missingNotices: { type: Array, default: () => [] },
});

const flash = computed(() => usePage().props.flash?.success);
const kind = ref(props.filters.kind ?? '');
const schoolYearId = ref(props.filters.schoolYearId ?? '');
const status = ref(props.filters.status ?? '');
const search = ref(props.filters.search ?? '');

const applyFilters = (page = 1) => {
    router.get(route('documents.index'), {
        tipo: kind.value || undefined,
        anio: schoolYearId.value || undefined,
        estado: status.value || undefined,
        buscar: search.value || undefined,
        pagina: page > 1 ? page : undefined,
    }, { preserveState: true, replace: true });
};

const voidingId = ref(null);
const voidForm = useForm({ reason: '' });

const openVoid = (id) => {
    voidingId.value = id;
    voidForm.reset();
    voidForm.clearErrors();
};

const submitVoid = (id) => {
    voidForm.post(route('documents.void', id), {
        preserveScroll: true,
        onSuccess: () => { voidingId.value = null; },
    });
};

const statusClasses = {
    valid: 'bg-green-100 text-green-800',
    expired: 'bg-amber-100 text-amber-800',
    voided: 'bg-red-100 text-red-800',
};
</script>

<template>
    <Head title="Documentos" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold leading-tight text-gray-800">Documentos del plantel</h1>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6">
                <p v-if="flash" role="status" class="rounded-md bg-green-50 px-4 py-3 text-sm text-green-800">{{ flash }}</p>

                <div v-if="missingNotices.length" role="note" class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-medium">Avisos de configuración del plantel</p>
                    <ul class="mt-1 list-disc pl-5">
                        <li v-for="notice in missingNotices" :key="notice">{{ notice }}</li>
                    </ul>
                </div>

                <form class="grid gap-3 rounded-lg bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="applyFilters(1)">
                    <div>
                        <InputLabel for="doc-kind" value="Tipo" />
                        <select id="doc-kind" v-model="kind" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                            <option value="">Todos</option>
                            <option v-for="item in kinds" :key="item.value" :value="item.value">{{ item.label }}</option>
                        </select>
                    </div>
                    <div>
                        <InputLabel for="doc-year" value="Año escolar" />
                        <select id="doc-year" v-model="schoolYearId" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                            <option value="">Todos</option>
                            <option v-for="year in schoolYears" :key="year.id" :value="year.id">{{ year.name }}</option>
                        </select>
                    </div>
                    <div>
                        <InputLabel for="doc-status" value="Estado" />
                        <select id="doc-status" v-model="status" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                            <option value="">Todos</option>
                            <option value="valid">Válido</option>
                            <option value="expired">Vencido</option>
                            <option value="voided">Anulado</option>
                        </select>
                    </div>
                    <div>
                        <InputLabel for="doc-search" value="Buscar" />
                        <TextInput id="doc-search" v-model="search" type="search" placeholder="Estudiante o código" class="mt-1 block w-full text-sm" />
                    </div>
                    <div class="flex items-end">
                        <PrimaryButton type="submit" class="w-full justify-center">Filtrar</PrimaryButton>
                    </div>
                </form>

                <section class="overflow-x-auto rounded-lg bg-white shadow-sm">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase text-gray-600">
                            <tr>
                                <th class="px-4 py-3">Estudiante</th>
                                <th class="px-4 py-3">Documento</th>
                                <th class="px-4 py-3">Período</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3">Emitido</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-if="!documents.length">
                                <td colspan="6" class="px-4 py-6 text-center text-gray-600">No hay documentos emitidos con esos filtros.</td>
                            </tr>
                            <template v-for="doc in documents" :key="doc.id">
                                <tr>
                                    <td class="px-4 py-3">
                                        <Link :href="route('students.show', doc.studentId)" class="font-medium text-indigo-700 hover:underline">
                                            {{ doc.studentFullName }}
                                        </Link>
                                        <span class="block text-xs text-gray-500">Código {{ doc.codeHint }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-900">{{ doc.kindLabel }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ doc.periodLabel }}</td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="statusClasses[doc.status] ?? 'bg-gray-100 text-gray-800'">
                                            {{ doc.statusLabel }}
                                        </span>
                                        <span v-if="doc.voidReason" class="mt-1 block text-xs text-red-700">{{ doc.voidReason }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">
                                        {{ doc.issuedAt }}
                                        <span v-if="doc.expiresAt" class="block text-xs text-gray-500">Vence: {{ doc.expiresAt }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex justify-end gap-3">
                                            <a v-if="doc.downloadable" :href="route('documents.download', doc.id)" class="font-medium text-indigo-700 hover:underline">
                                                Descargar PDF
                                            </a>
                                            <button v-if="doc.status !== 'voided'" type="button" class="font-medium text-red-700 hover:underline" @click="openVoid(doc.id)">
                                                Anular
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="voidingId === doc.id" class="bg-red-50/40">
                                    <td colspan="6" class="px-4 py-3">
                                        <form class="flex flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="submitVoid(doc.id)">
                                            <div class="flex-1">
                                                <InputLabel :for="`void-reason-${doc.id}`" value="Motivo de anulación (5 a 500 caracteres)" />
                                                <TextInput :id="`void-reason-${doc.id}`" v-model="voidForm.reason" required class="mt-1 block w-full text-sm" />
                                                <InputError :message="voidForm.errors.reason || voidForm.errors.document" />
                                            </div>
                                            <div class="flex gap-2">
                                                <DangerButton type="submit" :disabled="voidForm.processing">Confirmar anulación</DangerButton>
                                                <SecondaryButton type="button" @click="voidingId = null">Cancelar</SecondaryButton>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </section>

                <nav v-if="pagination.lastPage > 1" aria-label="Paginación de documentos" class="flex items-center justify-between text-sm text-gray-700">
                    <span>Página {{ pagination.page }} de {{ pagination.lastPage }} ({{ pagination.total }} documentos)</span>
                    <div class="flex gap-2">
                        <SecondaryButton type="button" :disabled="pagination.page <= 1" @click="applyFilters(pagination.page - 1)">Anterior</SecondaryButton>
                        <SecondaryButton type="button" :disabled="pagination.page >= pagination.lastPage" @click="applyFilters(pagination.page + 1)">Siguiente</SecondaryButton>
                    </div>
                </nav>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
