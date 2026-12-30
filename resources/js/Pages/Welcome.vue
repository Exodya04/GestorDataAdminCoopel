<script setup>
import { Link } from '@inertiajs/vue3';
import ScannerLayout from '@/Layouts/ScannerLayout.vue';

defineProps({
    canLogin: {
        type: Boolean,
    },
});
</script>

<template>
    <ScannerLayout title="Inicio">
        <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg">
            <div class="p-6 lg:p-8 border-b border-gray-200">
                <h1 class="text-2xl font-medium text-gray-900">Lectura de documentos</h1>
                <p class="mt-4 text-gray-500 leading-relaxed">
                    Escanea una INE, pasaporte, acta de nacimiento o de defunción, licencia para conducir
                    o carátula bancaria. Leemos sus datos y los validamos al momento.
                </p>
            </div>

            <div class="grid gap-6 bg-gray-200 bg-opacity-25 p-6 lg:p-8 sm:grid-cols-2">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Escáner</h2>
                    <p class="mt-2 text-sm text-gray-500">
                        Toma una foto con la cámara o sube una imagen o PDF.
                        <template v-if="!$page.props.auth.user">Necesitas una cuenta.</template>
                    </p>
                    <Link
                        :href="route('escaner')"
                        class="mt-4 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150"
                    >
                        Abrir escáner
                    </Link>
                </div>

                <div v-if="canLogin && (!$page.props.auth.user || $page.props.auth.user.is_admin)">
                    <h2 class="text-lg font-semibold text-gray-900">Panel</h2>
                    <p class="mt-2 text-sm text-gray-500">Consulta los escaneos de todos. Solo para administradores.</p>
                    <Link
                        :href="$page.props.auth.user ? route('dashboard') : route('login')"
                        class="mt-4 inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150"
                    >
                        {{ $page.props.auth.user ? 'Ir al panel' : 'Iniciar sesión' }}
                    </Link>
                </div>
            </div>
        </div>
    </ScannerLayout>
</template>
