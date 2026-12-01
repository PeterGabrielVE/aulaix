<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    board: { type: Object, required: true },
});

const createForm = useForm({
    student_id: '',
    scheduled_at: '',
    location: '',
    reason_category: 'academic',
    detail: '',
});

const activeAction = ref({ id: null, type: null });
const actionForm = useForm({
    scheduled_at: '',
    location: '',
    reason: '',
    note: '',
    outcome: 'attended',
    outcome_notes: '',
});

function submitCreate() {
    createForm.post(route('summons.store'), {
        preserveScroll: true,
        onSuccess: () => createForm.reset(),
    });
}

function openAction(id, type, currentLocation = '') {
    activeAction.value = { id, type };
    actionForm.reset();
    actionForm.clearErrors();
    actionForm.location = currentLocation;
}

function submitAction() {
    const { id, type } = activeAction.value;
    if (!id || !type) return;

    const routeMap = {
        reschedule: 'summons.reschedule',
        close: 'summons.close',
        cancel: 'summons.cancel',
        requestReschedule: 'summons.request-reschedule',
    };

    actionForm.post(route(routeMap[type], { summons: id }), {
        preserveScroll: true,
        onSuccess: () => {
            activeAction.value = { id: null, type: null };
            actionForm.reset();
        },
    });
}

function confirmAttendance(id) {
    router.post(route('summons.confirm', { summons: id }), {}, { preserveScroll: true });
}

function formatDate(iso) {
    try {
        return new Date(iso).toLocaleString('es-VE', { dateStyle: 'medium', timeStyle: 'short' });
    } catch {
        return iso;
    }
}
</script>

<template>
    <Head title="Citaciones" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-gray-900">Citaciones a representantes</h1>
            <p class="mt-1 text-sm text-gray-600">
                Convocatorias formales, confirmaciones de asistencia y acuerdos registrados.
            </p>
        </template>

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <section v-if="board.canCreate" aria-labelledby="nueva-citacion-heading" class="rounded-lg bg-white p-5 shadow-xs">
                <h2 id="nueva-citacion-heading" class="text-base font-semibold text-gray-900">Nueva citación</h2>

                <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitCreate">
                    <div>
                        <label for="summons-student-id" class="block text-sm font-medium text-gray-800">ID del estudiante</label>
                        <input
                            id="summons-student-id"
                            v-model="createForm.student_id"
                            type="number"
                            min="1"
                            required
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <p v-if="createForm.errors.student_id" class="mt-1 text-xs text-red-700">{{ createForm.errors.student_id }}</p>
                    </div>

                    <div>
                        <label for="summons-scheduled-at" class="block text-sm font-medium text-gray-800">Fecha y hora</label>
                        <input
                            id="summons-scheduled-at"
                            v-model="createForm.scheduled_at"
                            type="datetime-local"
                            required
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <p v-if="createForm.errors.scheduled_at" class="mt-1 text-xs text-red-700">{{ createForm.errors.scheduled_at }}</p>
                    </div>

                    <div>
                        <label for="summons-location" class="block text-sm font-medium text-gray-800">Lugar</label>
                        <input
                            id="summons-location"
                            v-model="createForm.location"
                            type="text"
                            maxlength="150"
                            required
                            placeholder="Ej. Coordinación de Primaria"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <p v-if="createForm.errors.location" class="mt-1 text-xs text-red-700">{{ createForm.errors.location }}</p>
                    </div>

                    <div>
                        <label for="summons-reason" class="block text-sm font-medium text-gray-800">Motivo</label>
                        <select
                            id="summons-reason"
                            v-model="createForm.reason_category"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="option in board.reasonOptions" :key="option.value" :value="option.value">
                                {{ option.label }}
                            </option>
                        </select>
                        <p v-if="createForm.errors.reason_category" class="mt-1 text-xs text-red-700">{{ createForm.errors.reason_category }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="summons-detail" class="block text-sm font-medium text-gray-800">Detalle de la citación</label>
                        <textarea
                            id="summons-detail"
                            v-model="createForm.detail"
                            rows="3"
                            maxlength="500"
                            required
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <p v-if="createForm.errors.detail" class="mt-1 text-xs text-red-700">{{ createForm.errors.detail }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="createForm.processing"
                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800 disabled:opacity-50"
                        >
                            Registrar y notificar citación
                        </button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="listado-citaciones-heading" class="rounded-lg bg-white p-5 shadow-xs">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-4">
                    <h2 id="listado-citaciones-heading" class="text-base font-semibold text-gray-900">Historial de citaciones</h2>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Filtrar por estado">
                        <Link
                            :href="route('summons.index')"
                            class="rounded-md px-3 py-1.5 text-xs font-medium"
                            :class="!board.statusFilter ? 'bg-indigo-700 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                        >
                            Todas
                        </Link>
                        <Link
                            v-for="st in board.statusOptions"
                            :key="st.value"
                            :href="route('summons.index', { status: st.value })"
                            class="rounded-md px-3 py-1.5 text-xs font-medium"
                            :class="board.statusFilter === st.value ? 'bg-indigo-700 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                        >
                            {{ st.label }}
                        </Link>
                    </div>
                </div>

                <p v-if="board.items.length === 0" class="py-8 text-center text-sm text-gray-600">
                    No hay citaciones registradas con este filtro.
                </p>

                <ul v-else class="divide-y divide-gray-200">
                    <li v-for="item in board.items" :key="item.id" class="space-y-3 py-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-900">{{ item.studentName }}</span>
                                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-800">
                                        {{ item.sectionLabel }}
                                    </span>
                                    <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800">
                                        {{ item.statusLabel }}
                                    </span>
                                </div>
                                <p class="text-sm text-gray-700">
                                    <strong>Fecha:</strong> {{ formatDate(item.scheduledAt) }} · <strong>Lugar:</strong> {{ item.location }} · <strong>Motivo:</strong> {{ item.reasonLabel }}
                                </p>
                                <p class="text-sm text-gray-700">{{ item.detail }}</p>
                                <p class="text-xs text-gray-600">Emitida por {{ item.createdByName }}</p>

                                <p v-if="item.rescheduleRequestNote" class="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                    <strong>Solicitud de reprogramación del representante:</strong> {{ item.rescheduleRequestNote }}
                                </p>
                                <p v-if="item.outcomeNotes" class="rounded-md bg-green-50 px-3 py-2 text-xs text-green-900">
                                    <strong>Acuerdos:</strong> {{ item.outcomeNotes }}
                                </p>
                                <p v-if="item.cancelReason" class="rounded-md bg-red-50 px-3 py-2 text-xs text-red-900">
                                    <strong>Motivo de cancelación:</strong> {{ item.cancelReason }}
                                </p>
                            </div>

                            <div v-if="!item.isFinal" class="flex flex-wrap gap-2">
                                <button
                                    v-if="item.canRespond && item.status === 'pending'"
                                    type="button"
                                    class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-800"
                                    @click="confirmAttendance(item.id)"
                                >
                                    Confirmar asistencia
                                </button>
                                <button
                                    v-if="item.canRespond && item.status === 'pending'"
                                    type="button"
                                    class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"
                                    @click="openAction(item.id, 'requestReschedule')"
                                >
                                    Solicitar reprogramación
                                </button>
                                <button
                                    v-if="item.canManage"
                                    type="button"
                                    class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"
                                    @click="openAction(item.id, 'reschedule', item.location)"
                                >
                                    Reprogramar
                                </button>
                                <button
                                    v-if="item.canManage"
                                    type="button"
                                    class="rounded-md bg-green-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-green-800"
                                    @click="openAction(item.id, 'close')"
                                >
                                    Cerrar
                                </button>
                                <button
                                    v-if="item.canManage"
                                    type="button"
                                    class="rounded-md bg-red-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-800"
                                    @click="openAction(item.id, 'cancel')"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </div>

                        <form
                            v-if="activeAction.id === item.id"
                            class="space-y-3 rounded-md border border-gray-200 bg-gray-50 p-4"
                            @submit.prevent="submitAction"
                        >
                            <template v-if="activeAction.type === 'requestReschedule'">
                                <label :for="`note-${item.id}`" class="block text-xs font-medium text-gray-800">
                                    Indica tu disponibilidad o motivo para reprogramar
                                </label>
                                <textarea
                                    :id="`note-${item.id}`"
                                    v-model="actionForm.note"
                                    rows="2"
                                    maxlength="300"
                                    required
                                    class="block w-full rounded-md border-gray-300 text-sm"
                                />
                            </template>

                            <template v-else-if="activeAction.type === 'reschedule'">
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label :for="`new-date-${item.id}`" class="block text-xs font-medium text-gray-800">Nueva fecha y hora</label>
                                        <input
                                            :id="`new-date-${item.id}`"
                                            v-model="actionForm.scheduled_at"
                                            type="datetime-local"
                                            required
                                            class="mt-1 block w-full rounded-md border-gray-300 text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label :for="`new-loc-${item.id}`" class="block text-xs font-medium text-gray-800">Lugar</label>
                                        <input
                                            :id="`new-loc-${item.id}`"
                                            v-model="actionForm.location"
                                            type="text"
                                            maxlength="150"
                                            class="mt-1 block w-full rounded-md border-gray-300 text-sm"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label :for="`reschedule-reason-${item.id}`" class="block text-xs font-medium text-gray-800">Motivo de reprogramación</label>
                                    <input
                                        :id="`reschedule-reason-${item.id}`"
                                        v-model="actionForm.reason"
                                        type="text"
                                        maxlength="300"
                                        required
                                        class="mt-1 block w-full rounded-md border-gray-300 text-sm"
                                    />
                                </div>
                            </template>

                            <template v-else-if="activeAction.type === 'close'">
                                <div>
                                    <label :for="`outcome-${item.id}`" class="block text-xs font-medium text-gray-800">Resultado</label>
                                    <select :id="`outcome-${item.id}`" v-model="actionForm.outcome" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                                        <option value="attended">Asistió</option>
                                        <option value="no_show">No asistió</option>
                                    </select>
                                </div>
                                <div>
                                    <label :for="`notes-${item.id}`" class="block text-xs font-medium text-gray-800">Acuerdos (opcional)</label>
                                    <textarea
                                        :id="`notes-${item.id}`"
                                        v-model="actionForm.outcome_notes"
                                        rows="2"
                                        maxlength="1000"
                                        class="mt-1 block w-full rounded-md border-gray-300 text-sm"
                                    />
                                </div>
                            </template>

                            <template v-else-if="activeAction.type === 'cancel'">
                                <label :for="`cancel-reason-${item.id}`" class="block text-xs font-medium text-gray-800">Motivo de cancelación</label>
                                <input
                                    :id="`cancel-reason-${item.id}`"
                                    v-model="actionForm.reason"
                                    type="text"
                                    maxlength="300"
                                    required
                                    class="block w-full rounded-md border-gray-300 text-sm"
                                />
                            </template>

                            <div class="flex gap-2">
                                <button
                                    type="submit"
                                    :disabled="actionForm.processing"
                                    class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-800"
                                >
                                    Guardar
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700"
                                    @click="activeAction = { id: null, type: null }"
                                >
                                    Descartar
                                </button>
                            </div>
                        </form>
                    </li>
                </ul>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
