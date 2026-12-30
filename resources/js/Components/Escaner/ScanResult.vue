<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import FieldList from "./FieldList.vue";
import ScanIcon from "./ScanIcon.vue";
import { documentLabel } from "@/Escaner/fields";
import { fieldRows } from "@/Escaner/fieldRows";
import type { ProcessResult } from "@/Escaner/types";

/**
 * Ficha de un resultado. La usan el escáner público (con consejos para repetir la foto)
 * y el detalle del panel (sin ellos). Los botones van en el slot `actions`.
 */
const props = withDefaults(defineProps<{ result: ProcessResult; photoUrl?: string; retakeHelp?: boolean; focus?: boolean }>(), {
  photoUrl: "",
  retakeHelp: false,
  focus: false,
});

const heading = ref<HTMLElement | null>(null);
onMounted(() => {
  if (props.focus) heading.value?.focus();
});

const tone = computed(() =>
  props.result.status === "ok" ? "ok" : props.result.status === "rechazado" ? "err" : "warn",
);

const toneStyles = {
  ok: { badge: "bg-green-100 text-green-700", chip: "bg-green-50 text-green-700 ring-green-600/20", icon: "check" },
  warn: { badge: "bg-amber-100 text-amber-700", chip: "bg-amber-50 text-amber-800 ring-amber-600/20", icon: "alert" },
  err: { badge: "bg-red-100 text-red-700", chip: "bg-red-50 text-red-700 ring-red-600/20", icon: "stop" },
} as const;

const title = computed(
  () =>
    ({
      ok: "Datos leídos",
      con_observaciones: "Revisa algunos datos",
      rechazado: "Necesitamos otra foto",
    })[props.result.status],
);

/** Varias credenciales en la misma foto: el servidor manda un resultado por cada una. */
const many = computed(() => props.result.documents ?? []);

/** El servidor reconoció el tipo pero leyó muy pocos datos (documento lejos o chico en la foto). */
const tooFew = computed(() => props.result.status === "rechazado" && props.result.message.startsWith("Datos insuficientes"));

const summary = computed(() => {
  const r = props.result;
  if (many.value.length) {
    const read = many.value.filter((d) => d.status !== "rechazado").length;
    if (r.status === "ok") return `Encontramos ${many.value.length} documentos en la foto. Comprueba que coincidan.`;
    if (r.status === "con_observaciones")
      return read === many.value.length
        ? `Encontramos ${many.value.length} documentos en la foto. Hay datos que conviene revisar; están marcados abajo.`
        : `Encontramos ${many.value.length} documentos en la foto y leímos ${read}. ${
            many.value.length - read === 1 ? "El otro necesita" : "Los demás necesitan"
          } otra foto.`;
    return `Encontramos ${many.value.length} documentos en la foto, pero no alcanzamos a leer ninguno.`;
  }
  if (r.status === "ok") return "Comprueba que coincidan con el documento.";
  if (r.status === "con_observaciones") return "Leímos el documento, pero hay datos que conviene revisar. Están marcados abajo.";
  // Rechazo: el mensaje del OCR es técnico y aquí se explica; el de RAD ya viene en palabras de la persona.
  if (r.backend === "rad") return r.message;
  if (r.blur?.is_blurry) return "La foto salió borrosa y no se alcanzan a leer los datos.";
  if (r.quality?.reasons.some((x) => x.startsWith("Reflejo"))) return "Un reflejo tapa parte del documento.";
  if (r.quality?.reasons.some((x) => x.startsWith("Resolución"))) return "El documento se ve muy pequeño en la foto.";
  if (tooFew.value) return "Reconocimos el documento, pero se ve muy lejos y no alcanzamos a leer sus datos.";
  if (r.classification?.document_type === "desconocido")
    return "No reconocimos una INE, un pasaporte, un acta de nacimiento o de defunción, una licencia para conducir ni una carátula bancaria.";
  if (r.classification && !r.classification.is_legible) return "No se alcanzan a leer los datos del documento.";
  return "No pudimos leer los datos de esta foto.";
});

// Sin clasificación (la foto se rechazó antes) no se afirma nada sobre el tipo de documento.
const docLabel = computed(() =>
  many.value.length
    ? `${many.value.length} documentos en la foto`
    : props.result.classification
    ? documentLabel(props.result.classification.document_type, props.result.classification.side)
    : "Foto enviada",
);

const single = computed(() => fieldRows(props.result));

/** Una ficha por credencial, en el orden de lectura de la foto (de arriba abajo, de izquierda a derecha). */
const cards = computed(() =>
  many.value.map((doc, i) => {
    const docTone = doc.status === "ok" ? "ok" : doc.status === "rechazado" ? "err" : "warn";
    return {
      id: `doc-${i}`,
      label: doc.classification ? documentLabel(doc.classification.document_type, doc.classification.side) : "Documento",
      tone: docTone,
      statusText: { ok: "Datos leídos", con_observaciones: "Revisar", rechazado: "No se pudo leer" }[doc.status],
      reason: doc.status === "rechazado" ? rejectReason(doc) : null,
      ...fieldRows(doc),
    };
  }),
);

function rejectReason(doc: ProcessResult): string {
  if (doc.quality?.reasons.some((x) => x.startsWith("Resolución"))) return "Se ve muy pequeño: toma una foto más cerca de este documento.";
  if (doc.quality?.reasons.some((x) => x.startsWith("Reflejo"))) return "Un reflejo lo tapa: inclínalo un poco y toma otra foto.";
  if (doc.classification?.document_type === "desconocido") return "No alcanzamos a reconocerlo: toma una foto solo de este documento.";
  return "No alcanzamos a leer sus datos: toma una foto solo de este documento.";
}

const retakeTips = computed(() => {
  const r = props.result;
  const tips: string[] = [];
  if (r.blur?.is_blurry) tips.push("Apoya los codos o el celular para que no se mueva, y espera a que enfoque.");
  if (r.quality && r.quality.glare_ratio > 0.02) tips.push("Inclina un poco el documento o apaga el flash para quitar el reflejo.");
  if ((r.quality && r.quality.reasons.some((x) => x.startsWith("Resolución"))) || tooFew.value)
    tips.push("Acerca el celular: el documento debe llenar el marco.");
  if (r.classification?.document_type === "desconocido")
    tips.push(
      r.backend === "rad"
        ? "Usa tu INE (frente o reverso), la página de datos del pasaporte, un acta de nacimiento o de defunción, un certificado de defunción, el frente de tu licencia o una carátula bancaria con CLABE."
        : "Usa tu INE (frente o reverso), la página de datos del pasaporte, un acta de nacimiento o de defunción, el frente de tu licencia de la CDMX o la carátula de tu cuenta de débito con RFC y CLABE.",
    );
  if (!tips.length) tips.push("Toma la foto con luz pareja y el documento completo dentro del marco.");
  return tips;
});

const technical = computed(() => {
  const r = props.result;
  const items = [
    { label: "Resultado", value: r.message },
    ...many.value.map((d, i) => ({ label: `Documento ${i + 1}`, value: d.message })),
  ];
  if (r.blur) items.push({ label: "Nitidez", value: `${r.blur.laplacian_variance.toFixed(0)} (mínimo ${r.blur.threshold.toFixed(0)})` });
  if (r.quality) {
    items.push({ label: "Reflejo", value: `${(r.quality.glare_ratio * 100).toFixed(1)} % del documento` });
    items.push({ label: "Resolución", value: `${r.quality.short_side_px} px de lado corto` });
    items.push({ label: "Recorte automático", value: r.quality.document_cropped ? "Sí" : "No, se usó la foto completa" });
  }
  items.push({ label: "Motor", value: { ocr: "OCR local", claude: "Claude", rad: "RAD" }[r.backend] });
  if (r.rad) items.push({ label: "Respuesta de RAD", value: `${r.rad.codigo} ${r.rad.estado}` });
  return items;
});
</script>

<template>
  <div class="space-y-6">
    <!-- Veredicto -->
    <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg">
      <div class="flex flex-col gap-6 p-6 lg:p-8 sm:flex-row sm:items-start">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full" :class="toneStyles[tone].badge" aria-hidden="true">
          <ScanIcon :name="toneStyles[tone].icon" :size="26" />
        </span>
        <div class="min-w-0 flex-1">
          <h1 ref="heading" tabindex="-1" class="text-2xl font-medium text-gray-900 focus:outline-none">{{ title }}</h1>
          <p class="mt-2 text-gray-500 leading-relaxed">{{ summary }}</p>
          <p class="mt-4 inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset" :class="toneStyles[tone].chip">
            {{ docLabel }}
          </p>
        </div>
        <img v-if="photoUrl" :src="photoUrl" alt="" class="h-24 w-auto self-start rounded-md object-cover ring-1 ring-gray-200" />
      </div>
    </div>

    <!-- Consejos para repetir la foto -->
    <div v-if="retakeHelp && result.status === 'rechazado'" class="bg-white overflow-hidden shadow sm:rounded-lg">
      <div class="px-6 py-4 border-b border-gray-200">
        <h2 class="text-lg font-medium text-gray-900">Para la siguiente foto</h2>
      </div>
      <ul class="list-disc space-y-2 px-6 py-4 pl-10 text-sm text-gray-600">
        <li v-for="tip in retakeTips" :key="tip">{{ tip }}</li>
      </ul>
    </div>

    <!-- Varias credenciales: una ficha por cada una -->
    <template v-if="cards.length">
      <section
        v-for="card in cards"
        :key="card.id"
        class="bg-white overflow-hidden shadow sm:rounded-lg"
        :aria-labelledby="card.id"
      >
        <header class="flex items-center justify-between gap-4 px-6 py-4 border-b border-gray-200">
          <h2 :id="card.id" class="text-lg font-medium text-gray-900">{{ card.label }}</h2>
          <span class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset" :class="toneStyles[card.tone].chip">
            <ScanIcon :name="toneStyles[card.tone].icon" :size="14" />
            {{ card.statusText }}
          </span>
        </header>
        <p v-if="card.reason" class="px-6 py-4 text-sm text-gray-600">{{ card.reason }}</p>
        <template v-else>
          <FieldList :rows="card.rows" />
          <ul v-if="card.otherIssues.length" class="list-disc space-y-1 border-t border-gray-100 px-6 py-4 pl-10 text-sm text-amber-800">
            <li v-for="issue in card.otherIssues" :key="issue.code + issue.field">{{ issue.message }}</li>
          </ul>
        </template>
      </section>
    </template>

    <!-- Un solo documento -->
    <template v-else-if="single.rows.length || single.otherIssues.length">
      <section v-if="single.rows.length" class="bg-white overflow-hidden shadow sm:rounded-lg" aria-labelledby="fields-title">
        <div class="px-6 py-4 border-b border-gray-200">
          <h2 id="fields-title" class="text-lg font-medium text-gray-900">Datos leídos</h2>
        </div>
        <FieldList :rows="single.rows" />
      </section>

      <section v-if="single.otherIssues.length" class="bg-white overflow-hidden shadow sm:rounded-lg" aria-labelledby="others-title">
        <div class="px-6 py-4 border-b border-gray-200">
          <h2 id="others-title" class="text-lg font-medium text-gray-900">Otras observaciones</h2>
        </div>
        <ul class="list-disc space-y-1 px-6 py-4 pl-10 text-sm text-amber-800">
          <li v-for="issue in single.otherIssues" :key="issue.code + issue.field">{{ issue.message }}</li>
        </ul>
      </section>
    </template>

    <!-- Detalles técnicos -->
    <details class="group bg-white overflow-hidden shadow sm:rounded-lg">
      <summary class="cursor-pointer select-none px-6 py-4 text-sm font-medium text-gray-700 hover:bg-gray-50">
        Detalles de la foto
      </summary>
      <dl class="divide-y divide-gray-100 border-t border-gray-200">
        <div v-for="item in technical" :key="item.label" class="grid gap-1 px-6 py-3 sm:grid-cols-3 sm:gap-4">
          <dt class="text-sm font-medium text-gray-500">{{ item.label }}</dt>
          <dd class="text-sm text-gray-900 sm:col-span-2">{{ item.value }}</dd>
        </div>
      </dl>
      <slot name="technical" />
    </details>

    <div v-if="$slots.actions" class="flex flex-col gap-3 sm:flex-row sm:justify-end">
      <slot name="actions" />
    </div>
  </div>
</template>
