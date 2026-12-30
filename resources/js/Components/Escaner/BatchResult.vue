<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import FieldList from "./FieldList.vue";
import ScanIcon from "./ScanIcon.vue";
import { typeMismatch, type BatchItem } from "@/Escaner/classify";
import { documentLabel } from "@/Escaner/fields";
import { fieldRows } from "@/Escaner/fieldRows";

/** Resultado de una foto con varios documentos: una ficha por cada uno, en el orden del clasificador. */
const props = defineProps<{ items: BatchItem[]; photoUrl: string }>();

const heading = ref<HTMLElement | null>(null);
onMounted(() => heading.value?.focus());

const chips = {
  ok: { class: "bg-green-50 text-green-700 ring-green-600/20", icon: "check", text: "Datos leídos" },
  warn: { class: "bg-amber-50 text-amber-800 ring-amber-600/20", icon: "alert", text: "Revisar" },
  err: { class: "bg-red-50 text-red-700 ring-red-600/20", icon: "stop", text: "Necesita otra foto" },
  none: { class: "bg-gray-50 text-gray-600 ring-gray-500/20", icon: "image", text: "Solo identificado" },
} as const;

const cards = computed(() =>
  props.items.map((item, i) => {
    const { detected, result, outcome } = item;
    const read = outcome === "read" && result && result.status !== "rechazado" ? result : null;
    const mismatch = typeMismatch(item);
    const warnings: string[] = [];
    if (detected.confirmar) warnings.push("No estamos seguros de qué documento es: confírmalo.");
    if (mismatch)
      warnings.push(`Al leerlo pareció otro documento (${documentLabel(result!.classification!.document_type, undefined)}).`);

    const chip: keyof typeof chips =
      outcome === "unsupported" ? "none"
      : !read ? "err"
      : read.status === "ok" && !warnings.length ? "ok"
      : "warn";

    const reason =
      outcome === "unsupported" ? "Lo identificamos, pero todavía no leemos los datos de este tipo de documento."
      : outcome === "failed" ? item.error
      : !read && result?.backend === "rad" ? result.message
      : !read ? "No alcanzamos a leer sus datos. Toma una foto más cerca, solo de este documento."
      : "";

    return { id: `lote-${i}`, label: detected.nombre, photoUrl: item.photoUrl, chip: chips[chip], warnings, reason, fields: read ? fieldRows(read) : null };
  }),
);

const readCount = computed(() => cards.value.filter((c) => c.fields).length);
const summary = computed(() => {
  const total = props.items.length;
  const found = total === 1 ? "Encontramos 1 documento en la foto" : `Encontramos ${total} documentos en la foto`;
  if (readCount.value === total) return `${found} y leímos los datos de ${total === 1 ? "él" : "todos"}. Comprueba que coincidan.`;
  if (!readCount.value) return `${found}, pero no pudimos leer los datos de ${total === 1 ? "él" : "ninguno"}.`;
  return `${found} y leímos los datos de ${readCount.value}. Abajo dice qué pasó con los demás.`;
});
</script>

<template>
  <div class="space-y-6">
    <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg">
      <div class="flex flex-col gap-6 p-6 lg:p-8 sm:flex-row sm:items-start">
        <div class="min-w-0 flex-1">
          <h1 ref="heading" tabindex="-1" class="text-2xl font-medium text-gray-900 focus:outline-none">Documentos en la foto</h1>
          <p class="mt-2 text-gray-500 leading-relaxed">{{ summary }}</p>
        </div>
        <img :src="photoUrl" alt="" class="h-24 w-auto self-start rounded-md object-cover ring-1 ring-gray-200" />
      </div>
    </div>

    <section v-for="card in cards" :key="card.id" class="bg-white overflow-hidden shadow sm:rounded-lg" :aria-labelledby="card.id">
      <header class="flex items-center gap-4 px-6 py-4 border-b border-gray-200">
        <img v-if="card.photoUrl" :src="card.photoUrl" alt="" class="h-12 w-12 shrink-0 rounded object-cover ring-1 ring-gray-200" />
        <h2 :id="card.id" class="min-w-0 flex-1 text-lg font-medium text-gray-900">{{ card.label }}</h2>
        <span class="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset" :class="card.chip.class">
          <ScanIcon :name="card.chip.icon" :size="14" />
          {{ card.chip.text }}
        </span>
      </header>
      <ul v-if="card.warnings.length" class="list-disc space-y-1 px-6 py-4 pl-10 text-sm text-amber-800">
        <li v-for="warning in card.warnings" :key="warning">{{ warning }}</li>
      </ul>
      <p v-if="card.reason" class="px-6 py-4 text-sm text-gray-600">{{ card.reason }}</p>
      <template v-if="card.fields">
        <FieldList :rows="card.fields.rows" />
        <ul v-if="card.fields.otherIssues.length" class="list-disc space-y-1 border-t border-gray-100 px-6 py-4 pl-10 text-sm text-amber-800">
          <li v-for="issue in card.fields.otherIssues" :key="issue.code + issue.field">{{ issue.message }}</li>
        </ul>
      </template>
    </section>

    <div class="flex flex-col gap-3 sm:flex-row sm:justify-end">
      <slot name="actions" />
    </div>
  </div>
</template>
