<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    announcements: { type: Object, required: true },
});

const form = useForm({
    title: '',
    body: '',
    audience_type: props.announcements.canTargetInstitutionWide ? 'institution' : 'grade',
    target_roles: 'both',
    audience_level: 'primaria',
    audience_grade: props.announcements.allowedGrades[0]?.code ?? '',
    audience_section_id: props.announcements.allowedSections[0]?.id ?? '',
});

const roleLabels = {
    guardians: 'Representantes',
    teachers: 'Docentes',
    both: 'Representantes y docentes',
};

function submit() {
    form.post(route('announcements.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset('title', 'body'),
    });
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
    <Head title="Comunicados" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-gray-900">Comunicados institucionales</h1>
            <p class="mt-1 text-sm text-gray-600">
                Envía circulares por audiencia. Una vez enviados, los comunicados son inmutables.
            </p>
        </template>

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <section aria-labelledby="nuevo-comunicado-heading" class="rounded-lg bg-white p-5 shadow-xs">
                <h2 id="nuevo-comunicado-heading" class="text-base font-semibold text-gray-900">Redactar comunicado</h2>

                <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <div class="sm:col-span-2">
                        <label for="ann-title" class="block text-sm font-medium text-gray-800">Título</label>
                        <input
                            id="ann-title"
                            v-model="form.title"
                            type="text"
                            maxlength="150"
                            required
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <p v-if="form.errors.title" class="mt-1 text-xs text-red-700">{{ form.errors.title }}</p>
                    </div>

                    <div>
                        <label for="ann-audience-type" class="block text-sm font-medium text-gray-800">Audiencia</label>
                        <select
                            id="ann-audience-type"
                            v-model="form.audience_type"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-if="announcements.canTargetInstitutionWide" value="institution">Todo el plantel</option>
                            <option v-if="announcements.canTargetInstitutionWide" value="level">Por nivel educativo</option>
                            <option value="grade">Por grado</option>
                            <option value="section">Por sección</option>
                        </select>
                        <p v-if="form.errors.audience_type" class="mt-1 text-xs text-red-700">{{ form.errors.audience_type }}</p>
                    </div>

                    <div>
                        <label for="ann-target-roles" class="block text-sm font-medium text-gray-800">Destinatarios</label>
                        <select
                            id="ann-target-roles"
                            v-model="form.target_roles"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="both">Representantes y docentes</option>
                            <option value="guardians">Solo representantes</option>
                            <option value="teachers">Solo docentes</option>
                        </select>
                        <p v-if="form.errors.target_roles" class="mt-1 text-xs text-red-700">{{ form.errors.target_roles }}</p>
                    </div>

                    <div v-if="form.audience_type === 'level'">
                        <label for="ann-level" class="block text-sm font-medium text-gray-800">Nivel educativo</label>
                        <select
                            id="ann-level"
                            v-model="form.audience_level"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="inicial">Educación Inicial</option>
                            <option value="primaria">Educación Primaria</option>
                            <option value="media_general">Educación Media General</option>
                        </select>
                    </div>

                    <div v-if="form.audience_type === 'grade'">
                        <label for="ann-grade" class="block text-sm font-medium text-gray-800">Grado</label>
                        <select
                            id="ann-grade"
                            v-model="form.audience_grade"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="grade in announcements.allowedGrades" :key="grade.code" :value="grade.code">
                                {{ grade.name }}
                            </option>
                        </select>
                    </div>

                    <div v-if="form.audience_type === 'section'">
                        <label for="ann-section" class="block text-sm font-medium text-gray-800">Sección</label>
                        <select
                            id="ann-section"
                            v-model="form.audience_section_id"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="section in announcements.allowedSections" :key="section.id" :value="section.id">
                                {{ section.gradeName }} «{{ section.letter }}»
                            </option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="ann-body" class="block text-sm font-medium text-gray-800">Mensaje</label>
                        <textarea
                            id="ann-body"
                            v-model="form.body"
                            rows="4"
                            maxlength="2000"
                            required
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <p v-if="form.errors.body" class="mt-1 text-xs text-red-700">{{ form.errors.body }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-md bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-800 disabled:opacity-50"
                        >
                            Enviar comunicado
                        </button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="historial-comunicados-heading" class="rounded-lg bg-white p-5 shadow-xs">
                <h2 id="historial-comunicados-heading" class="text-base font-semibold text-gray-900">Historial de comunicados</h2>

                <p v-if="announcements.items.length === 0" class="py-8 text-center text-sm text-gray-600">
                    Aún no se han enviado comunicados en este plantel.
                </p>

                <ul v-else class="mt-4 divide-y divide-gray-200">
                    <li v-for="item in announcements.items" :key="item.id" class="space-y-1.5 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold text-gray-900">{{ item.title }}</h3>
                            <time class="text-xs text-gray-600" :datetime="item.sentAt">{{ formatDate(item.sentAt) }}</time>
                        </div>
                        <p class="whitespace-pre-line text-sm text-gray-700">{{ item.body }}</p>
                        <div class="flex flex-wrap gap-3 text-xs text-gray-600">
                            <span><strong>Audiencia:</strong> {{ item.audienceLabel }} ({{ roleLabels[item.targetRoles] ?? item.targetRoles }})</span>
                            <span><strong>Destinatarios:</strong> {{ item.recipientCount }}</span>
                            <span><strong>Lecturas:</strong> {{ item.readCount }} de {{ item.accountRecipientCount }} cuentas</span>
                            <span><strong>Enviado por:</strong> {{ item.authorName }}</span>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
