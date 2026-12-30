<script setup>
import { Head, Link } from '@inertiajs/vue3';
import ApplicationMark from '@/Components/ApplicationMark.vue';

defineProps({
    title: String,
});

const appName = import.meta.env.VITE_APP_NAME || 'Escáner';
</script>

<template>
    <div>
        <Head :title="title" />

        <div class="min-h-screen bg-gray-100">
            <nav class="bg-white border-b border-gray-100">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="flex justify-between items-center gap-4 h-16">
                        <Link :href="route('home')" class="flex shrink-0 items-center gap-3">
                            <ApplicationMark class="block h-9 w-auto" />
                            <span class="font-semibold text-gray-800">{{ appName }}</span>
                        </Link>

                        <!-- El nombre siempre a la vista: en un equipo compartido se nota si la sesión es de otra persona. -->
                        <div v-if="$page.props.auth.user" class="flex min-w-0 items-center gap-4 text-sm font-medium text-gray-600">
                            <Link v-if="$page.props.auth.user.is_admin" :href="route('dashboard')" class="hover:text-gray-900">
                                Panel
                            </Link>
                            <span class="truncate text-gray-500" :title="$page.props.auth.user.email">{{ $page.props.auth.user.name }}</span>
                            <Link :href="route('logout')" method="post" as="button" class="hover:text-gray-900">Salir</Link>
                        </div>
                        <Link
                            v-else
                            :href="route('login')"
                            class="text-sm font-medium text-gray-600 hover:text-gray-900"
                        >
                            Iniciar sesión
                        </Link>
                    </div>
                </div>
            </nav>

            <header v-if="$slots.header" class="bg-white shadow">
                <div class="max-w-3xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <main class="py-8 sm:py-12">
                <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
