<script setup lang="ts">
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import ScanResult from "@/Components/Escaner/ScanResult.vue";
import { formatDateTime } from "@/Escaner/labels";
import type { ProcessResult } from "@/Escaner/types";

const props = defineProps<{
  scan: { id: number; status: string; document_type: string | null; created_at: string; user: { name: string; email: string } | null; result: ProcessResult };
}>();

const rawJson = computed(() => JSON.stringify(props.scan.result, null, 2));
</script>

<template>
  <AppLayout :title="`Escaneo #${scan.id}`">
    <template #header>
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 class="font-semibold text-xl text-gray-800 leading-tight">Escaneo #{{ scan.id }}</h2>
          <p class="mt-1 text-sm text-gray-500">
            {{ formatDateTime(scan.created_at) }} ·
            {{ scan.user ? `Escaneado por ${scan.user.name} (${scan.user.email})` : "Sin usuario" }}
          </p>
        </div>
        <Link :href="route('dashboard')" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">← Volver a escaneos</Link>
      </div>
    </template>

    <div class="py-12">
      <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
        <ScanResult :result="scan.result">
          <template #technical>
            <details class="border-t border-gray-200">
              <summary class="cursor-pointer select-none px-6 py-4 text-sm font-medium text-gray-700 hover:bg-gray-50">
                JSON completo de la API
              </summary>
              <pre class="max-h-[32rem] overflow-auto bg-gray-50 px-6 py-4 text-xs leading-relaxed text-gray-800">{{ rawJson }}</pre>
            </details>
          </template>
        </ScanResult>
      </div>
    </div>
  </AppLayout>
</template>
