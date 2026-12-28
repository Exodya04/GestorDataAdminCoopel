<script setup lang="ts">
import { onBeforeUnmount, ref, shallowRef } from "vue";
import ScannerLayout from "@/Layouts/ScannerLayout.vue";
import PrimaryButton from "@/Components/PrimaryButton.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import ScanIcon from "@/Components/Escaner/ScanIcon.vue";
import StartStep from "@/Components/Escaner/StartStep.vue";
import CameraStep from "@/Components/Escaner/CameraStep.vue";
import ProcessingStep from "@/Components/Escaner/ProcessingStep.vue";
import ScanResult from "@/Components/Escaner/ScanResult.vue";
import { ApiError, extractDocument, normalizePhoto } from "@/Escaner/api";
import type { ProcessResult } from "@/Escaner/types";

type Screen = "start" | "camera" | "processing" | "result" | "error";

// La foto vive solo en memoria del navegador: Laravel la reenvía a la API de OCR y no la guarda.
const screen = ref<Screen>("start");
const result = shallowRef<ProcessResult | null>(null);
const photoUrl = ref("");
const errorMessage = ref("");
const fileInput = ref<HTMLInputElement | null>(null);
let controller: AbortController | null = null;
let lastPhoto: Blob | null = null;

function isPdf(blob: Blob): boolean {
  return blob.type === "application/pdf" || (blob instanceof File && /\.pdf$/i.test(blob.name));
}

function setPhoto(blob: Blob | null) {
  if (photoUrl.value) URL.revokeObjectURL(photoUrl.value);
  // Un PDF no se puede mostrar como <img>: las vistas dibujan una hoja genérica.
  photoUrl.value = blob && !isPdf(blob) ? URL.createObjectURL(blob) : "";
  lastPhoto = blob;
}

function reset() {
  controller?.abort();
  setPhoto(null);
  result.value = null;
}

function openCamera() {
  reset();
  screen.value = "camera";
}

function openGallery() {
  fileInput.value?.click();
}

async function onFile(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = "";
  if (file) await process(file);
}

async function process(raw: Blob) {
  reset();
  screen.value = "processing";
  controller = new AbortController();
  try {
    // El PDF va tal cual (la API convierte su primera página); las fotos se reducen.
    const photo = isPdf(raw) ? raw : await normalizePhoto(raw);
    setPhoto(photo);
    result.value = await extractDocument(route("escaner.extraer"), photo, controller.signal);
    screen.value = "result";
  } catch (error) {
    if (controller?.signal.aborted) return;
    errorMessage.value = error instanceof ApiError || error instanceof Error ? error.message : "Algo salió mal.";
    screen.value = "error";
  }
}

function cancel() {
  reset();
  screen.value = "start";
}

function retry() {
  if (lastPhoto) void process(lastPhoto);
  else screen.value = "start";
}

onBeforeUnmount(reset);
</script>

<template>
  <ScannerLayout title="Escáner">
    <input
      ref="fileInput"
      class="sr-only"
      type="file"
      accept="image/jpeg,image/png,image/webp,image/heic,image/heif,application/pdf,.pdf"
      tabindex="-1"
      aria-hidden="true"
      @change="onFile"
    />

    <StartStep v-if="screen === 'start'" @camera="openCamera" @gallery="openGallery" />
    <CameraStep v-else-if="screen === 'camera'" @captured="process" @gallery="openGallery" @close="screen = 'start'" />
    <ProcessingStep v-else-if="screen === 'processing'" :photo-url="photoUrl" @cancel="cancel" />

    <ScanResult v-else-if="screen === 'result' && result" :result="result" :photo-url="photoUrl" retake-help focus>
      <template #actions>
        <!-- Rechazo: lo urgente es repetir la foto. Éxito: volver al inicio para escanear otro. -->
        <template v-if="result.status === 'rechazado'">
          <SecondaryButton class="justify-center py-3" @click="cancel">Volver al inicio</SecondaryButton>
          <SecondaryButton class="justify-center gap-2 py-3" @click="openGallery">
            <ScanIcon name="image" :size="18" /> Elegir otra foto o PDF
          </SecondaryButton>
          <PrimaryButton type="button" class="justify-center gap-2 py-3" @click="openCamera">
            <ScanIcon name="camera" :size="18" /> Tomar otra foto
          </PrimaryButton>
        </template>
        <PrimaryButton v-else type="button" class="justify-center gap-2 py-3" @click="cancel">
          <ScanIcon name="retry" :size="18" /> Escanear otro documento
        </PrimaryButton>
      </template>
    </ScanResult>

    <div v-else class="bg-white overflow-hidden shadow-xl sm:rounded-lg" role="alert">
      <div class="p-6 lg:p-8 text-center">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-100 text-red-700">
          <ScanIcon name="alert" :size="26" />
        </span>
        <h1 class="mt-4 text-2xl font-medium text-gray-900">No pudimos leer la foto</h1>
        <p class="mt-2 text-gray-500">{{ errorMessage }}</p>
      </div>
      <div class="flex flex-col gap-3 bg-gray-50 px-6 py-4 sm:flex-row sm:justify-end">
        <SecondaryButton class="justify-center gap-2 py-3" @click="cancel">
          <ScanIcon name="back" :size="18" /> Volver al inicio
        </SecondaryButton>
        <PrimaryButton type="button" class="justify-center gap-2 py-3" @click="retry">
          <ScanIcon name="retry" :size="18" /> Intentar de nuevo
        </PrimaryButton>
      </div>
    </div>
  </ScannerLayout>
</template>
