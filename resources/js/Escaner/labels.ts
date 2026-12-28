// Textos del panel para el resumen de cada escaneo (columnas de `document_scans`).
import { documentLabel } from "./fields";
import type { DocumentType, Status } from "./types";

export const STATUS_LABELS: Record<Status, string> = {
  ok: "Datos leídos",
  con_observaciones: "Con observaciones",
  rechazado: "Rechazado",
};

export const STATUS_CHIPS: Record<Status, string> = {
  ok: "bg-green-50 text-green-700 ring-green-600/20",
  con_observaciones: "bg-amber-50 text-amber-800 ring-amber-600/20",
  rechazado: "bg-red-50 text-red-700 ring-red-600/20",
};

/** `null`: la foto se rechazó antes de clasificarla. `varios`: la foto traía varias credenciales. */
export function typeLabel(type: string | null, count = 1): string {
  if (type === null) return "Sin reconocer";
  if (type === "varios") return `${count} documentos`;
  return documentLabel(type as DocumentType, undefined);
}

const dateTime = new Intl.DateTimeFormat("es-MX", { dateStyle: "medium", timeStyle: "short" });

export function formatDateTime(iso: string): string {
  return dateTime.format(new Date(iso));
}
