<script setup lang="ts">
import ScanIcon from "./ScanIcon.vue";
import type { FieldRow } from "@/Escaner/fieldRows";

defineProps<{ rows: FieldRow[] }>();
</script>

<template>
  <dl class="divide-y divide-gray-100">
    <div
      v-for="row in rows"
      :key="row.key"
      class="grid gap-1 px-6 py-3 sm:grid-cols-3 sm:gap-4"
      :class="{ 'bg-red-50': row.severity === 'err', 'bg-amber-50': row.severity === 'warn' }"
    >
      <dt class="text-sm font-medium text-gray-500">{{ row.label }}</dt>
      <dd class="text-sm text-gray-900 sm:col-span-2">
        <span v-if="row.value" class="whitespace-pre-line break-words" :class="{ 'font-mono tracking-wide': row.mono }">{{ row.value }}</span>
        <span v-else class="italic text-gray-400">Sin leer</span>
        <span
          v-for="note in row.notes"
          :key="note"
          class="mt-1 flex items-start gap-1.5 text-xs"
          :class="row.severity === 'err' ? 'text-red-700' : 'text-amber-700'"
        >
          <ScanIcon name="alert" :size="16" class="shrink-0" />
          {{ note }}
        </span>
      </dd>
    </div>
  </dl>
</template>
