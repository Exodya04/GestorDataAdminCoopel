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
import BatchResult from "@/Components/Escaner/BatchResult.vue";
import { ApiError, classifyPhoto, extractDocument, normalizePhoto } from "@/Escaner/api";
import { cropDocument, documentType, pickExpected, type BatchItem, type DetectedDocument } from "@/Escaner/classify";
import type { DocumentType, ProcessResult } from "@/Escaner/types";

const props = defineProps<{
  /** Hay clasificador, así que una foto puede traer varios documentos. */
  classifies: boolean;
  /** Tipos de documento de los que se leen los datos. */
  readable: DocumentType[];
  /** Cuántos documentos de una foto se leen a la vez. */
  parallel: number;
}>();

type Screen = "start" | "camera" | "processing" | "result" | "batch" | "error";

// La foto vive solo en memoria del navegador: Laravel la manda a leer y no la guarda.
const screen = ref<Screen>("start");
const result = shallowRef<ProcessResult | null>(null);
const batch = shallowRef<BatchItem[]>([]);
const progress = ref<{ title: string; detail: string } | undefined>();
const photoUrl = ref("");
const errorMessage = ref("");
const fileInput = ref<HTMLInputElement | null>(null);
let controller: AbortController | null = null;
let lastPhoto: Blob | null = null;

function isPdf(blob: Blob): boolean {
  return blob.type === "application/pdf" || (blob instanceof File && /\.pdf$/i.test(blob.name));
}

/** `original`: lo que se vuelve a procesar con «Intentar de nuevo» (la foto sin reducir). */
function setPhoto(blob: Blob | null, original: Blob | null = blob) {
  if (photoUrl.value) URL.revokeObjectURL(photoUrl.value);
  // Un PDF no se puede mostrar como <img>: las vistas dibujan una hoja genérica.
  photoUrl.value = blob && !isPdf(blob) ? URL.createObjectURL(blob) : "";
  lastPhoto = original;
}

function reset() {
  controller?.abort();
  setPhoto(null);
  result.value = null;
  for (const item of batch.value) if (item.photoUrl) URL.revokeObjectURL(item.photoUrl);
  batch.value = [];
  progress.value = undefined;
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
  // La señal es de esta corrida: si se cancela y se empieza otra, `controller` ya es el de la nueva.
  const { signal } = (controller = new AbortController());
  try {
    // El PDF va tal cual; las fotos se reducen.
    const photo = isPdf(raw) ? raw : await normalizePhoto(raw);
    signal.throwIfAborted();
    setPhoto(photo, raw);
    // El clasificador no recibe PDF: esos van directo a leerse.
    if (props.classifies && !isPdf(raw)) {
      await processBatch(raw, photo, signal);
      return;
    }
    const read = await extractDocument(route("escaner.extraer"), photo, null, signal);
    signal.throwIfAborted();
    result.value = read;
    screen.value = "result";
  } catch (error) {
    if (signal.aborted) return;
    errorMessage.value = error instanceof ApiError || error instanceof Error ? error.message : "Algo salió mal.";
    screen.value = "error";
  }
}

/** Identifica los documentos en la foto reducida y lee cada uno recortado de la original. */
async function processBatch(raw: Blob, photo: Blob, signal: AbortSignal) {
  progress.value = { title: "Buscando los documentos", detail: "Vemos qué documentos hay en la foto." };
  const detected = await classifyPhoto(route("escaner.clasificar"), photo, signal);
  signal.throwIfAborted();
  if (!detected.length) throw new Error("No encontramos ningún documento en la foto.");

  const source = await createImageBitmap(raw, { imageOrientation: "from-image" });
  const alone = detected.length === 1;
  const items: BatchItem[] = new Array(detected.length);
  let next = 0;
  let done = 0;
  const showProgress = () => {
    progress.value = alone
      ? { title: "Leyendo tu documento", detail: detected[0]!.nombre }
      : { title: `Leyendo ${detected.length} documentos`, detail: done ? `Listos ${done} de ${detected.length}.` : "Extraemos los datos de cada uno." };
  };
  const worker = async () => {
    while (next < detected.length && !signal.aborted) {
      const i = next++;
      items[i] = await readDocument(detected[i]!, source, photo, alone, signal);
      done++;
      if (!signal.aborted) showProgress();
    }
  };

  showProgress();
  // Se espera a todos aunque uno se cancele, para no soltar la foto mientras otro la recorta.
  await Promise.allSettled(Array.from({ length: Math.min(props.parallel, detected.length) }, worker));
  source.close();
  if (signal.aborted) {
    for (const item of items) if (item?.photoUrl) URL.revokeObjectURL(item.photoUrl);
    signal.throwIfAborted();
  }
  batch.value = items;
  screen.value = "batch";
}

async function readDocument(
  detected: DetectedDocument, source: ImageBitmap, photo: Blob, alone: boolean, signal: AbortSignal,
): Promise<BatchItem> {
  const item: BatchItem = { detected, photoUrl: "", outcome: "failed", result: null, error: "" };
  let crop: Blob;
  try {
    if (detected.caja) crop = await cropDocument(source, detected.caja);
    else if (alone) crop = photo;
    else throw new Error("No pudimos ubicarlo en la foto. Toma una foto solo de este documento.");
  } catch (error) {
    return { ...item, error: (error as Error).message };
  }

  const expected = documentType(detected);
  if (!expected || !props.readable.includes(expected)) return { ...item, photoUrl: URL.createObjectURL(crop), outcome: "unsupported" };
  try {
    const read = pickExpected(await extractDocument(route("escaner.extraer"), crop, expected, signal), expected);
    return { ...item, photoUrl: URL.createObjectURL(crop), outcome: "read", result: read };
  } catch (error) {
    if (signal.aborted) throw error;
    // Que falle uno no tira los demás.
    return { ...item, photoUrl: URL.createObjectURL(crop), error: (error as Error).message };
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

    <StartStep v-if="screen === 'start'" :several="classifies" :readable="readable" @camera="openCamera" @gallery="openGallery" />
    <CameraStep v-else-if="screen === 'camera'" @captured="process" @gallery="openGallery" @close="screen = 'start'" />
    <ProcessingStep v-else-if="screen === 'processing'" :photo-url="photoUrl" v-bind="progress" @cancel="cancel" />

    <BatchResult v-else-if="screen === 'batch'" :items="batch" :photo-url="photoUrl">
      <template #actions>
        <SecondaryButton class="justify-center gap-2 py-3" @click="openGallery">
          <ScanIcon name="image" :size="18" /> Elegir otra foto o PDF
        </SecondaryButton>
        <PrimaryButton type="button" class="justify-center gap-2 py-3" @click="cancel">
          <ScanIcon name="retry" :size="18" /> Escanear otros documentos
        </PrimaryButton>
      </template>
    </BatchResult>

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
