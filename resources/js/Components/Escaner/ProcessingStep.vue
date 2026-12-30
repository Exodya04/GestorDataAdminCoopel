<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";

withDefaults(defineProps<{ photoUrl: string; title?: string; detail?: string }>(), {
  title: "Leyendo tu documento",
  detail: "Revisamos la nitidez y extraemos los datos.",
});
defineEmits<{ cancel: [] }>();

// Una lectura puede tardar hasta medio minuto: a los 6 s se avisa, sin quitar el avance.
const slow = ref(false);
let timer: number | undefined;
onMounted(() => (timer = window.setTimeout(() => (slow.value = true), 6000)));
onBeforeUnmount(() => window.clearTimeout(timer));
</script>

<template>
  <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg" aria-busy="true">
    <div class="p-6 lg:p-8">
      <figure class="relative mx-auto max-w-sm overflow-hidden rounded-lg bg-gray-100">
        <img v-if="photoUrl" :src="photoUrl" alt="Foto que se está leyendo" class="block w-full" />
        <!-- Un PDF no se puede mostrar como imagen: se dibuja una hoja genérica. -->
        <svg
          v-else
          viewBox="0 0 170 220"
          class="mx-auto block w-40 py-6"
          role="img"
          aria-label="Documento PDF que se está leyendo"
        >
          <rect x="1" y="1" width="168" height="218" rx="8" class="fill-white stroke-gray-300" stroke-width="2" />
          <rect x="22" y="22" width="78" height="8" rx="4" class="fill-gray-400" />
          <rect x="22" y="44" width="126" height="6" rx="3" class="fill-gray-200" />
          <rect x="22" y="58" width="104" height="6" rx="3" class="fill-gray-200" />
          <rect x="22" y="80" width="126" height="6" rx="3" class="fill-gray-200" />
          <rect x="22" y="94" width="90" height="6" rx="3" class="fill-gray-200" />
          <rect x="22" y="116" width="126" height="6" rx="3" class="fill-gray-200" />
          <rect x="22" y="130" width="112" height="6" rx="3" class="fill-gray-200" />
          <rect x="22" y="152" width="70" height="6" rx="3" class="fill-gray-200" />
          <text x="148" y="202" text-anchor="end" class="fill-indigo-500 text-[14px] font-semibold">PDF</text>
        </svg>
        <span class="scan" aria-hidden="true" />
      </figure>

      <div class="mt-6 text-center" role="status" aria-live="polite">
        <h1 class="text-lg font-medium text-gray-900">{{ title }}</h1>
        <p class="mt-2 text-sm text-gray-500">{{ detail }}</p>
        <p v-if="slow" class="mt-1 text-sm text-gray-500">Puede tardar hasta medio minuto.</p>
      </div>
    </div>

    <div class="flex justify-center bg-gray-50 px-6 py-4">
      <SecondaryButton @click="$emit('cancel')">Cancelar</SecondaryButton>
    </div>
  </div>
</template>

<style scoped>
.scan {
  position: absolute;
  left: 0;
  right: 0;
  top: 0;
  height: 3px;
  background: rgb(99 102 241);
  box-shadow: 0 0 12px rgb(99 102 241 / 0.7);
  animation: scan 2s ease-in-out infinite alternate;
}

@keyframes scan {
  from {
    top: 0;
  }
  to {
    top: calc(100% - 3px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .scan {
    animation: none;
    display: none;
  }
}
</style>
