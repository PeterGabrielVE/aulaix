<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
    inbox: { type: Object, required: true },
    preferences: { type: Object, required: true },
});

const prefForm = useForm({
    email_announcements: props.preferences.emailAnnouncements,
    email_academic: props.preferences.emailAcademic,
});

const categoryLabels = {
    calendar: 'Calendario escolar',
    attendance: 'Asistencia',
    report_card: 'Boletas',
    summons: 'Citaciones',
    announcement: 'Comunicado',
};

function markRead(id) {
    router.post(route('notifications.read', { notification: id }), {}, { preserveScroll: true });
}

function markAllRead() {
    router.post(route('notifications.read-all'), {}, { preserveScroll: true });
}

function savePreferences() {
    prefForm.put(route('notifications.preferences'), { preserveScroll: true });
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
    <Head title="Notificaciones" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-gray-900">Notificaciones</h1>
                    <p class="mt-1 text-sm text-gray-600">
                        Avisos internos del plantel y configuración de correos electrónicos.
                    </p>
                </div>

                <button
                    v-if="inbox.unreadCount > 0"
                    type="button"
                    class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                    @click="markAllRead"
                >
                    Marcar todas como leídas ({{ inbox.unreadCount }})
                </button>
            </div>
        </template>

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <section aria-labelledby="bandeja-heading" class="rounded-lg bg-white p-5 shadow-xs">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-4">
                    <h2 id="bandeja-heading" class="text-base font-semibold text-gray-900">Bandeja</h2>
                    <div class="flex items-center gap-2" role="group" aria-label="Filtrar notificaciones">
                        <Link
                            :href="route('notifications.index')"
                            class="rounded-md px-3 py-1.5 text-sm font-medium focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                            :class="!inbox.onlyUnread ? 'bg-indigo-700 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                        >
                            Todas
                        </Link>
                        <Link
                            :href="route('notifications.index', { unread: 1 })"
                            class="rounded-md px-3 py-1.5 text-sm font-medium focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                            :class="inbox.onlyUnread ? 'bg-indigo-700 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                        >
                            No leídas ({{ inbox.unreadCount }})
                        </Link>
                    </div>
                </div>

                <p v-if="inbox.items.length === 0" class="py-8 text-center text-sm text-gray-600">
                    {{ inbox.onlyUnread ? 'No tienes notificaciones sin leer.' : 'Aún no has recibido notificaciones.' }}
                </p>

                <ul v-else class="divide-y divide-gray-200">
                    <li
                        v-for="item in inbox.items"
                        :key="item.id"
                        class="flex flex-col gap-3 py-4 sm:flex-row sm:items-start sm:justify-between"
                        :class="{ 'bg-indigo-50/40 -mx-5 px-5': !item.readAt }"
                    >
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-800">
                                    {{ categoryLabels[item.category] ?? item.category }}
                                </span>
                                <span
                                    v-if="!item.readAt"
                                    class="inline-flex rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-800"
                                >
                                    Sin leer
                                </span>
                                <time class="text-xs text-gray-600" :datetime="item.createdAt">
                                    {{ formatDate(item.createdAt) }}
                                </time>
                            </div>
                            <h3 class="text-sm font-semibold text-gray-900">{{ item.title }}</h3>
                            <p class="whitespace-pre-line text-sm text-gray-700">{{ item.body }}</p>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <Link
                                v-if="item.actionUrl && item.actionUrl !== '/notificaciones'"
                                :href="item.actionUrl"
                                class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                            >
                                Ver detalle
                            </Link>
                            <button
                                v-if="!item.readAt"
                                type="button"
                                class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-600"
                                @click="markRead(item.id)"
                            >
                                Marcar leída
                            </button>
                        </div>
                    </li>
                </ul>

                <nav
                    v-if="inbox.lastPage > 1"
                    aria-label="Paginación de notificaciones"
                    class="mt-4 flex items-center justify-between border-t border-gray-200 pt-4 text-sm"
                >
                    <span class="text-gray-600">Página {{ inbox.page }} de {{ inbox.lastPage }}</span>
                    <div class="flex gap-2">
                        <Link
                            v-if="inbox.page > 1"
                            :href="route('notifications.index', { unread: inbox.onlyUnread ? 1 : undefined, page: inbox.page - 1 })"
                            class="rounded-md border border-gray-300 px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Anterior
                        </Link>
                        <Link
                            v-if="inbox.page < inbox.lastPage"
                            :href="route('notifications.index', { unread: inbox.onlyUnread ? 1 : undefined, page: inbox.page + 1 })"
                            class="rounded-md border border-gray-300 px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Siguiente
                        </Link>
                    </div>
                </nav>
            </section>

            <section aria-labelledby="preferencias-heading" class="rounded-lg bg-white p-5 shadow-xs">
                <h2 id="preferencias-heading" class="text-base font-semibold text-gray-900">Preferencias de correo</h2>
                <p class="mt-1 text-sm text-gray-600">
                    La bandeja interna y las citaciones formales siempre se envían. Puedes ajustar si deseas copias por correo para comunicados y avisos académicos.
                </p>

                <form class="mt-4 space-y-4" @submit.prevent="savePreferences">
                    <div class="flex items-start gap-3">
                        <input
                            id="pref-announcements"
                            v-model="prefForm.email_announcements"
                            type="checkbox"
                            class="mt-1 h-4 w-4 rounded border-gray-300 text-indigo-700 focus:ring-indigo-600"
                        />
                        <label for="pref-announcements" class="text-sm text-gray-800">
                            <span class="font-medium">Comunicados institucionales</span>
                            <span class="block text-gray-600">Recibir copia por correo cuando dirección o coordinación envíen circulares.</span>
                        </label>
                    </div>

                    <div class="flex items-start gap-3">
                        <input
                            id="pref-academic"
                            v-model="prefForm.email_academic"
                            type="checkbox"
                            class="mt-1 h-4 w-4 rounded border-gray-300 text-indigo-700 focus:ring-indigo-600"
                        />
                        <label for="pref-academic" class="text-sm text-gray-800">
                            <span class="font-medium">Avisos académicos</span>
                            <span class="block text-gray-600">Recibir copia por correo sobre cierres de lapso, alertas de asistencia y boletas emitidas.</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        :disabled="prefForm.processing"
                        class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800 disabled:opacity-50"
                    >
                        Guardar preferencias
                    </button>
                </form>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
