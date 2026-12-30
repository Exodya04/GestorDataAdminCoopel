<script setup lang="ts">
import { computed, reactive, watch } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { EyeIcon } from "@heroicons/vue/20/solid";
import AppLayout from "@/Layouts/AppLayout.vue";
import { STATUS_CHIPS, STATUS_LABELS, formatDateTime, typeLabel } from "@/Escaner/labels";
import type { Status } from "@/Escaner/types";

interface ScanRow {
  id: number;
  status: Status;
  document_type: string | null;
  documents_count: number;
  issues_count: number;
  message: string;
  created_at: string;
  /** Vacío en los escaneos de cuando el escáner era público. */
  user: { name: string; email: string } | null;
}

interface Paginator<T> {
  data: T[];
  links: { url: string | null; label: string; active: boolean }[];
  from: number | null;
  to: number | null;
  total: number;
}

const props = defineProps<{
  scans: Paginator<ScanRow>;
  filters: { status: string; type: string; user: string };
  totals: Partial<Record<Status, number>>;
  types: string[];
  /** Quienes han escaneado algo. */
  users: { id: number; name: string; email: string }[];
}>();

const form = reactive({ ...props.filters });

// Cada cambio de filtro recarga la tabla desde la primera página, sin perder la posición.
watch(form, () => {
  router.get(
    route("dashboard"),
    Object.fromEntries(Object.entries(form).filter(([, v]) => v !== "")),
    { preserveState: true, preserveScroll: true, replace: true },
  );
});

const filtered = computed(() => Object.values(form).some((v) => v !== ""));
const total = computed(() => Object.values(props.totals).reduce((sum, n) => sum + (n ?? 0), 0));

const stats = computed(() => [
  { status: "", label: "Total", value: total.value, accent: "text-gray-900" },
  { status: "ok", label: STATUS_LABELS.ok, value: props.totals.ok ?? 0, accent: "text-green-600" },
  { status: "con_observaciones", label: STATUS_LABELS.con_observaciones, value: props.totals.con_observaciones ?? 0, accent: "text-amber-600" },
  { status: "rechazado", label: STATUS_LABELS.rechazado, value: props.totals.rechazado ?? 0, accent: "text-red-600" },
]);

/** Etiquetas de la paginación de Laravel ("&laquo; Previous", "Next &raquo;") en español. */
function pageLabel(label: string): string {
  if (label.includes("Previous") || label.includes("laquo")) return "Anterior";
  if (label.includes("Next") || label.includes("raquo")) return "Siguiente";
  return label;
}
</script>

<template>
  <AppLayout title="Escaneos">
    <template #header>
      <div class="flex flex-wrap items-center justify-between gap-4">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Escaneos</h2>
        <Link
          :href="route('escaner')"
          class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150"
        >
          Abrir escáner
        </Link>
      </div>
    </template>

    <div class="py-12">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
        <!-- Totales por estatus (también filtran) -->
        <div class="grid grid-cols-2 gap-4 px-4 sm:px-0 lg:grid-cols-4">
          <button
            v-for="stat in stats"
            :key="stat.label"
            type="button"
            class="bg-white overflow-hidden shadow sm:rounded-lg px-6 py-5 text-left transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500"
            :class="{ 'ring-2 ring-indigo-500': form.status === stat.status }"
            :aria-pressed="form.status === stat.status"
            @click="form.status = stat.status"
          >
            <p class="text-sm font-medium text-gray-500">{{ stat.label }}</p>
            <p class="mt-1 text-3xl font-semibold" :class="stat.accent">{{ stat.value }}</p>
          </button>
        </div>

        <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg">
          <!-- Filtros -->
          <div class="flex flex-wrap items-end gap-4 px-6 py-4 border-b border-gray-200">
            <label class="block">
              <span class="block text-sm font-medium text-gray-700">Estatus</span>
              <select v-model="form.status" class="mt-1 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                <option value="">Todos</option>
                <option v-for="(label, value) in STATUS_LABELS" :key="value" :value="value">{{ label }}</option>
              </select>
            </label>
            <label class="block">
              <span class="block text-sm font-medium text-gray-700">Tipo de documento</span>
              <select v-model="form.type" class="mt-1 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                <option value="">Todos</option>
                <option v-for="type in types" :key="type" :value="type">{{ type === "varios" ? "Varios documentos" : typeLabel(type) }}</option>
                <option value="sin_tipo">Sin reconocer</option>
              </select>
            </label>
            <label class="block">
              <span class="block text-sm font-medium text-gray-700">Usuario</span>
              <select v-model="form.user" class="mt-1 max-w-xs border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                <option value="">Todos</option>
                <option v-for="user in users" :key="user.id" :value="String(user.id)">{{ user.name }} ({{ user.email }})</option>
                <option value="sin_usuario">Sin usuario</option>
              </select>
            </label>
            <p class="ml-auto text-sm text-gray-500">
              <template v-if="scans.total">Mostrando {{ scans.from }}–{{ scans.to }} de {{ scans.total }}</template>
            </p>
          </div>

          <!-- Tabla -->
          <div v-if="scans.data.length" class="relative overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
              <thead class="bg-gray-50">
                <tr>
                  <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Fecha</th>
                  <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Usuario</th>
                  <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Documento</th>
                  <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Estatus</th>
                  <th scope="col" class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Avisos</th>
                  <th scope="col" class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Mensaje</th>
                  <th scope="col" class="relative px-6 py-3"></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-200 bg-white">
                <tr v-for="scan in scans.data" :key="scan.id" class="hover:bg-gray-50">
                  <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">{{ formatDateTime(scan.created_at) }}</td>
                  <td class="max-w-[10rem] truncate px-6 py-4 text-sm" :class="scan.user ? 'text-gray-900' : 'text-gray-400'" :title="scan.user?.email">
                    {{ scan.user?.name ?? "Sin usuario" }}
                  </td>
                  <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900">{{ typeLabel(scan.document_type, scan.documents_count) }}</td>
                  <td class="whitespace-nowrap px-6 py-4 text-sm">
                    <span class="inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset" :class="STATUS_CHIPS[scan.status]">
                      {{ STATUS_LABELS[scan.status] }}
                    </span>
                  </td>
                  <td class="whitespace-nowrap px-6 py-4 text-right text-sm tabular-nums text-gray-500">{{ scan.issues_count }}</td>
                  <td class="max-w-xs truncate px-6 py-4 text-sm text-gray-500" :title="scan.message">{{ scan.message }}</td>
                  <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                    <Link
                      :href="route('escaneos.show', scan.id)"
                      class="inline-flex items-center rounded-md p-1 text-indigo-600 hover:bg-indigo-50 hover:text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                      :title="`Ver escaneo #${scan.id}`"
                    >
                      <EyeIcon class="h-5 w-5" aria-hidden="true" />
                      <span class="sr-only">Ver escaneo #{{ scan.id }}</span>
                    </Link>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else class="px-6 py-16 text-center">
            <p class="text-lg font-medium text-gray-900">
              {{ filtered ? "No hay escaneos con esos filtros" : "Todavía no hay escaneos" }}
            </p>
            <p class="mt-2 text-sm text-gray-500">
              {{ filtered ? "Prueba con otro estatus, tipo de documento o usuario." : "Los documentos que se lean en el escáner aparecerán aquí." }}
            </p>
          </div>

          <!-- Paginación -->
          <nav v-if="scans.links.length > 3" class="flex flex-wrap justify-center gap-1 border-t border-gray-200 px-6 py-4" aria-label="Paginación">
            <template v-for="link in scans.links" :key="link.label">
              <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                class="rounded-md px-3 py-1.5 text-sm"
                :class="link.active ? 'bg-gray-800 text-white' : 'text-gray-700 hover:bg-gray-100'"
                :aria-current="link.active ? 'page' : undefined"
              >
                {{ pageLabel(link.label) }}
              </Link>
              <span v-else class="rounded-md px-3 py-1.5 text-sm text-gray-300">{{ pageLabel(link.label) }}</span>
            </template>
          </nav>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
