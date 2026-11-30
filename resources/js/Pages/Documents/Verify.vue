<script setup>
import { Head } from '@inertiajs/vue3';

const props = defineProps({
    document: { type: Object, default: null },
});

const statusStyles = {
    valid: 'bg-green-100 text-green-900 border-green-300',
    expired: 'bg-amber-100 text-amber-900 border-amber-300',
    voided: 'bg-red-100 text-red-900 border-red-300',
};
</script>

<template>
    <Head title="Verificación de documento" />

    <div class="min-h-screen bg-gray-50 px-4 py-8 sm:py-12">
        <main class="mx-auto max-w-lg rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200">
            <h1 class="text-xl font-semibold text-gray-900">Verificación de documento</h1>

            <div v-if="!document" role="status" class="mt-6 rounded-md border border-gray-300 bg-gray-50 p-4 text-sm text-gray-800">
                <p class="font-semibold text-gray-900">Documento no encontrado</p>
                <p class="mt-1 text-gray-700">
                    No se encontró ningún documento emitido con este código en este plantel. Verifica que el enlace o código sea correcto.
                </p>
            </div>

            <div v-else class="mt-6 space-y-5">
                <div
                    role="status"
                    class="rounded-md border px-4 py-3 text-sm font-semibold"
                    :class="statusStyles[document.status] ?? 'bg-gray-100 text-gray-900 border-gray-300'"
                >
                    Estado: {{ document.statusLabel }}
                </div>

                <dl class="divide-y divide-gray-100 text-sm">
                    <div class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-gray-600">Plantel</dt>
                        <dd class="mt-1 text-gray-900 sm:col-span-2 sm:mt-0">
                            {{ document.institutionName }}
                            <span v-if="document.institutionDeaCode" class="block text-xs text-gray-600">
                                Código DEA: {{ document.institutionDeaCode }}
                            </span>
                        </dd>
                    </div>
                    <div class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-gray-600">Tipo de documento</dt>
                        <dd class="mt-1 text-gray-900 sm:col-span-2 sm:mt-0">{{ document.kindLabel }}</dd>
                    </div>
                    <div class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-gray-600">Período</dt>
                        <dd class="mt-1 text-gray-900 sm:col-span-2 sm:mt-0">{{ document.periodLabel }}</dd>
                    </div>
                    <div class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-gray-600">Estudiante</dt>
                        <dd class="mt-1 text-gray-900 sm:col-span-2 sm:mt-0">
                            {{ document.studentInitials }} · ID {{ document.studentIdLast4 }}
                        </dd>
                    </div>
                    <div class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-gray-600">Emitido</dt>
                        <dd class="mt-1 text-gray-900 sm:col-span-2 sm:mt-0">{{ document.issuedAt }}</dd>
                    </div>
                    <div v-if="document.expiresAt" class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-gray-600">Válido hasta</dt>
                        <dd class="mt-1 text-gray-900 sm:col-span-2 sm:mt-0">{{ document.expiresAt }}</dd>
                    </div>
                    <div v-if="document.voidedAt" class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="font-medium text-gray-600">Anulado el</dt>
                        <dd class="mt-1 text-gray-900 sm:col-span-2 sm:mt-0">{{ document.voidedAt }}</dd>
                    </div>
                </dl>

                <p class="text-xs text-gray-600">
                    Por protección de datos de menores, esta página muestra únicamente la información mínima necesaria para validar la autenticidad del documento.
                </p>
            </div>
        </main>
    </div>
</template>
