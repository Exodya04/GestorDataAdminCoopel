<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import PrimaryButton from "@/Components/PrimaryButton.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import ScanIcon from "./ScanIcon.vue";
import type { DocMode } from "@/Escaner/frameQuality";
import { useCamera } from "@/Escaner/useCamera";
import { useFrameQuality } from "@/Escaner/useFrameQuality";

const emit = defineEmits<{ captured: [photo: Blob]; gallery: []; close: [] }>();

const { video, state, start, stop, capture } = useCamera();
const busy = ref(false);
const flash = ref(false);
const mode = ref<DocMode>("card");
/** Proporción real del video: la caja de la cámara la copia para mostrar la imagen completa, sin recortes. */
const aspect = ref("16 / 9");
const checking = computed(() => state.value === "live" && !busy.value && !flash.value);

// El escáner es la imagen completa de la cámara (lo mismo que se envía). El semáforo solo guía:
// no sabe si hay un documento enfrente, así que la foto la toma la persona.
const { verdict, metrics } = useFrameQuality(video, mode, checking);
const ready = computed(() => verdict.value?.level === "good");
/** Con `?calidad` en la URL se ven las medidas crudas, para calibrar con la cámara real. */
const showMetrics = new URLSearchParams(location.search).has("calidad");

const hintClass = computed(
  () =>
    ({
      good: "bg-green-50 text-green-800 ring-green-600/20",
      warn: "bg-amber-50 text-amber-800 ring-amber-600/20",
      bad: "bg-red-50 text-red-800 ring-red-600/20",
    })[verdict.value?.level ?? "warn"],
);

const cornerClass = computed(
  () =>
    ({
      good: "border-green-400",
      warn: "border-amber-400",
      bad: "border-red-400",
    })[verdict.value?.level ?? "warn"],
);

const modes: { value: DocMode; label: string }[] = [
  { value: "card", label: "Credencial o pasaporte" },
  { value: "sheet", label: "Acta o carátula" },
];

onMounted(start);

function onMetadata() {
  const el = video.value;
  if (el?.videoWidth && el.videoHeight) aspect.value = `${el.videoWidth} / ${el.videoHeight}`;
}

function close() {
  stop();
  emit("close");
}

function gallery() {
  stop();
  emit("gallery");
}

async function shoot() {
  if (busy.value || state.value !== "live") return;
  busy.value = true;
  try {
    const photo = await capture();
    flash.value = true;
    stop();
    emit("captured", photo);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg">
    <div class="flex items-center justify-between gap-4 px-6 py-4 border-b border-gray-200">
      <h1 class="text-lg font-medium text-gray-900">Toma la foto</h1>
      <button
        type="button"
        class="rounded-md p-1 text-gray-400 hover:text-gray-600 focus:outline-none focus:ring-2 focus:ring-indigo-500"
        aria-label="Cerrar cámara"
        @click="close"
      >
        <ScanIcon name="close" />
      </button>
    </div>

    <section v-if="state === 'denied' || state === 'unavailable'" class="p-6 lg:p-8 text-center" role="alert">
      <ScanIcon name="camera" :size="36" class="mx-auto text-gray-400" />
      <h2 class="mt-4 text-lg font-medium text-gray-900">
        {{ state === "denied" ? "No tenemos permiso para usar la cámara" : "La cámara no está disponible" }}
      </h2>
      <p class="mt-2 text-sm text-gray-500">
        {{
          state === "denied"
            ? "Permite el acceso a la cámara en la configuración del navegador, o elige una foto que ya tengas."
            : "Este navegador no puede abrir la cámara aquí. Puedes elegir una foto de tu galería."
        }}
      </p>
      <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
        <PrimaryButton type="button" class="justify-center gap-2 py-3" @click="$emit('gallery')">
          <ScanIcon name="image" :size="18" /> Elegir una foto
        </PrimaryButton>
        <SecondaryButton v-if="state === 'denied'" class="justify-center gap-2 py-3" @click="start">
          <ScanIcon name="retry" :size="18" /> Intentar de nuevo
        </SecondaryButton>
      </div>
    </section>

    <template v-else>
      <div class="px-6 pt-6">
        <div class="inline-flex rounded-md shadow-sm" role="group" aria-label="Qué documento vas a fotografiar">
          <button
            v-for="(m, i) in modes"
            :key="m.value"
            type="button"
            :aria-pressed="mode === m.value"
            class="px-4 py-2 text-xs font-semibold uppercase tracking-widest border border-gray-300 focus:z-10 focus:outline-none focus:ring-2 focus:ring-indigo-500"
            :class="[
              i === 0 ? 'rounded-l-md' : '-ml-px rounded-r-md',
              mode === m.value ? 'bg-gray-800 border-gray-800 text-white' : 'bg-white text-gray-700 hover:bg-gray-50',
            ]"
            @click="mode = m.value"
          >
            {{ m.label }}
          </button>
        </div>

        <p
          v-if="state === 'live'"
          class="mt-4 rounded-md px-3 py-2 text-sm font-medium ring-1 ring-inset"
          :class="hintClass"
          role="status"
        >
          {{ verdict?.message ?? "Coloca el documento frente a la cámara" }}
        </p>
        <p v-else class="mt-4 rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-600" role="status">
          Abriendo la cámara…
        </p>

        <p v-if="showMetrics && metrics" class="mt-2 font-mono text-xs text-gray-500" aria-hidden="true">
          nitidez {{ metrics.sharpness.toFixed(0) }} · mov {{ metrics.motion?.toFixed(1) ?? "–" }} ·
          reflejo {{ (metrics.glare * 100).toFixed(1) }}% · luz {{ metrics.brightness.toFixed(0) }}
        </p>
      </div>

      <div class="p-6">
        <div
          class="relative mx-auto w-full overflow-hidden rounded-lg bg-gray-900 transition"
          :class="{ 'opacity-40': flash }"
          :style="{ aspectRatio: aspect }"
        >
          <video
            ref="video"
            class="absolute inset-0 h-full w-full object-contain"
            playsinline
            muted
            autoplay
            aria-label="Vista de la cámara"
            @loadedmetadata="onMetadata"
            @resize="onMetadata"
          />
          <template v-if="state === 'live' || state === 'starting'">
            <span class="corner left-3 top-3 border-l-4 border-t-4 rounded-tl-lg" :class="cornerClass" />
            <span class="corner right-3 top-3 border-r-4 border-t-4 rounded-tr-lg" :class="cornerClass" />
            <span class="corner right-3 bottom-3 border-r-4 border-b-4 rounded-br-lg" :class="cornerClass" />
            <span class="corner left-3 bottom-3 border-l-4 border-b-4 rounded-bl-lg" :class="cornerClass" />
          </template>
        </div>
      </div>

      <div class="flex items-center justify-between gap-4 px-6 pb-6">
        <SecondaryButton class="gap-2" aria-label="Elegir una foto de la galería" @click="gallery">
          <ScanIcon name="image" :size="18" />
          <span class="hidden sm:inline">Galería</span>
        </SecondaryButton>

        <button
          type="button"
          class="h-16 w-16 rounded-full border-4 bg-white shadow-md transition focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-40"
          :class="ready ? 'border-green-500 ring-4 ring-green-200' : 'border-gray-300'"
          :aria-label="ready ? 'Tomar foto (la imagen se ve bien)' : 'Tomar foto'"
          :disabled="state !== 'live' || busy"
          @click="shoot"
        >
          <span class="mx-auto block h-11 w-11 rounded-full" :class="ready ? 'bg-green-500' : 'bg-gray-800'" />
        </button>

        <span class="w-[88px] sm:w-[120px]" aria-hidden="true" />
      </div>
    </template>
  </div>
</template>

<style scoped>
.corner {
  position: absolute;
  width: 2.25rem;
  height: 2.25rem;
  transition: border-color 0.2s;
}
</style>
