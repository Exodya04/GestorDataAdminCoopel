<script setup lang="ts">
import PrimaryButton from "@/Components/PrimaryButton.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import ScanIcon from "./ScanIcon.vue";
import type { DocumentType } from "@/Escaner/types";

defineProps<{ several?: boolean; readable: DocumentType[] }>();
defineEmits<{ camera: []; gallery: [] }>();

const tips = [
  { icon: "light", text: "Luz pareja y sin flash directo." },
  { icon: "frame", text: "El documento completo, sin cortar las orillas." },
  { icon: "hand", text: "Sin dedos encima de los datos." },
] as const;
</script>

<template>
  <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg">
    <div class="p-6 lg:p-8 border-b border-gray-200">
      <div class="flex items-center justify-center rounded-lg bg-gray-50 py-8" aria-hidden="true">
        <svg viewBox="0 0 320 202" class="w-64 max-w-full">
          <rect x="14" y="14" width="292" height="174" rx="14" class="fill-white stroke-gray-300" stroke-width="2" />
          <rect x="34" y="40" width="70" height="88" rx="6" class="fill-indigo-100" />
          <rect x="120" y="44" width="120" height="9" rx="4.5" class="fill-gray-400" />
          <rect x="120" y="64" width="92" height="7" rx="3.5" class="fill-gray-300" />
          <rect x="120" y="80" width="140" height="7" rx="3.5" class="fill-gray-300" />
          <rect x="120" y="102" width="74" height="7" rx="3.5" class="fill-gray-300" />
          <rect x="120" y="118" width="110" height="7" rx="3.5" class="fill-gray-300" />
          <rect x="34" y="148" width="226" height="8" rx="4" class="fill-gray-200" />
          <rect x="34" y="164" width="190" height="8" rx="4" class="fill-gray-200" />
          <path
            class="stroke-indigo-500"
            fill="none"
            stroke-width="4"
            stroke-linecap="round"
            d="M4 34V12a8 8 0 0 1 8-8h22M286 4h22a8 8 0 0 1 8 8v22M316 168v22a8 8 0 0 1-8 8h-22M34 198H12a8 8 0 0 1-8-8v-22"
          />
          <rect x="14" y="0" width="292" height="2.5" rx="1.25" class="fill-indigo-500 sweep" />
        </svg>
      </div>

      <h1 class="mt-8 text-2xl font-medium text-gray-900">{{ several ? "Escanea tus documentos" : "Escanea tu documento" }}</h1>
      <p class="mt-4 text-gray-500 leading-relaxed">
        INE (frente o reverso), pasaporte, acta de nacimiento o de defunción,
        <template v-if="readable.includes('certificado_defuncion')">certificado de defunción, licencia para conducir</template>
        <template v-else>licencia para conducir de la CDMX</template>
        o carátula bancaria. Leemos los datos y te los mostramos para que los revises.
        <template v-if="several">Puedes poner varios en la misma foto, separados y sin encimarlos.</template>
      </p>
    </div>

    <ul class="bg-gray-200 bg-opacity-25 grid gap-4 p-6 lg:p-8 sm:grid-cols-3">
      <li v-for="tip in tips" :key="tip.icon" class="flex items-start gap-3 text-sm text-gray-600">
        <ScanIcon :name="tip.icon" :size="22" class="shrink-0 text-indigo-500" />
        <span>{{ tip.text }}</span>
      </li>
    </ul>

    <div class="flex flex-col gap-3 p-6 lg:p-8 sm:flex-row">
      <PrimaryButton type="button" class="justify-center gap-2 py-3 sm:flex-1" @click="$emit('camera')">
        <ScanIcon name="camera" :size="18" />
        Abrir cámara
      </PrimaryButton>
      <SecondaryButton class="justify-center gap-2 py-3 sm:flex-1" @click="$emit('gallery')">
        <ScanIcon name="image" :size="18" />
        Elegir foto o PDF
      </SecondaryButton>
    </div>

    <p class="flex items-center gap-2 px-6 pb-6 lg:px-8 text-xs text-gray-500">
      <ScanIcon name="lock" :size="16" class="shrink-0" />
      La foto no se guarda. Los datos leídos quedan registrados a tu nombre para que el equipo los revise.
    </p>
  </div>
</template>

<style scoped>
.sweep {
  animation: sweep 2.6s ease-in-out infinite;
}

@keyframes sweep {
  0%,
  100% {
    transform: translateY(14px);
    opacity: 0;
  }
  15%,
  85% {
    opacity: 1;
  }
  50% {
    transform: translateY(186px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .sweep {
    animation: none;
    opacity: 0;
  }
}
</style>
