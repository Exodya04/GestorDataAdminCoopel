// Foto con varios documentos: el clasificador dice qué hay y dónde, y aquí se recorta cada uno.
import type { DocumentType, ProcessResult } from "./types";

/** Orillas del documento de 0 a 1000, relativas al alto y ancho de la foto. */
export interface Box {
  ymin: number;
  xmin: number;
  ymax: number;
  xmax: number;
}

/** Contrato de `POST /clasifica` (clasificador-seguimiento, app.py::Documento). */
export interface DetectedDocument {
  tipo: string;
  nombre: string;
  leyenda: string;
  se_lee: boolean;
  confirmar: boolean;
  caja: Box | null;
}

/** Un documento de la foto con lo que se logró hacer con él. */
export interface BatchItem {
  detected: DetectedDocument;
  /** Recorte que se mandó a leer; vacío si no se mandó. */
  photoUrl: string;
  /** `unsupported`: se identificó, pero todavía no se leen los datos de ese tipo. */
  outcome: "read" | "unsupported" | "failed";
  result: ProcessResult | null;
  error: string;
}

/** Tipos del clasificador que tienen ficha en el escáner. Cuáles se leen lo dice Laravel (`readable`). */
const DOCUMENT_TYPES: Record<string, DocumentType> = {
  credencial_elector: "ine",
  pasaporte: "pasaporte",
  acta_nacimiento: "acta_nacimiento",
  acta_defuncion: "acta_defuncion",
  certificado_defuncion: "certificado_defuncion",
  licencia_conducir: "licencia_conducir",
  caratula_bancaria: "caratula_bancaria",
};

export function documentType(detected: DetectedDocument): DocumentType | null {
  return DOCUMENT_TYPES[detected.tipo] ?? null;
}

/** El recorte puede alcanzar a un vecino y el OCR regresar varios: se queda el del tipo esperado. */
export function pickExpected(result: ProcessResult, expected: DocumentType): ProcessResult {
  return result.documents?.find((d) => d.classification?.document_type === expected) ?? result;
}

/** Al leerlo se reconoció un tipo distinto al que dijo el clasificador. */
export function typeMismatch(item: BatchItem): boolean {
  const read = item.result?.classification?.document_type;
  return !!read && read !== "desconocido" && read !== documentType(item.detected);
}

/** Aire alrededor de la caja, en proporción a su tamaño: las cajas del modelo no son exactas. */
const MARGIN = 0.03;

/**
 * Recorta un documento de la foto original. Se usa la original y no la reducida porque una credencial
 * junto a varias actas ocupa poco: reducida queda por debajo de lo que el OCR acepta.
 */
export async function cropDocument(source: ImageBitmap, box: Box, maxSide = 2400): Promise<Blob> {
  const padX = (box.xmax - box.xmin) * MARGIN;
  const padY = (box.ymax - box.ymin) * MARGIN;
  const x0 = (Math.max(0, box.xmin - padX) / 1000) * source.width;
  const y0 = (Math.max(0, box.ymin - padY) / 1000) * source.height;
  const width = (Math.min(1000, box.xmax + padX) / 1000) * source.width - x0;
  const height = (Math.min(1000, box.ymax + padY) / 1000) * source.height - y0;
  if (width < 1 || height < 1) throw new Error("No se pudo ubicar el documento en la foto.");

  const scale = Math.min(1, maxSide / Math.max(width, height));
  const canvas = document.createElement("canvas");
  canvas.width = Math.max(1, Math.round(width * scale));
  canvas.height = Math.max(1, Math.round(height * scale));
  canvas.getContext("2d")!.drawImage(source, x0, y0, width, height, 0, 0, canvas.width, canvas.height);
  return new Promise((resolve, reject) =>
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error("No se pudo preparar la foto."))), "image/jpeg", 0.95),
  );
}
