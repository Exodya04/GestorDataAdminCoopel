import type { DetectedDocument } from "./classify";
import type { DocumentType, ProcessResult } from "./types";

// Laravel recibe la foto, la manda a leer (RAD o la API de OCR), guarda el resultado y lo regresa.
const TIMEOUT_MS = 130_000; // Laravel espera hasta 120 s a que se lea

export class ApiError extends Error {
  constructor(message: string, readonly status?: number) {
    super(message);
  }
}

/** Token CSRF que Laravel deja en la cookie XSRF-TOKEN (lo acepta en la cabecera X-XSRF-TOKEN). */
function xsrfToken(): string {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match ? decodeURIComponent(match[1]!) : "";
}

/** Lee los datos de un solo documento (o de la foto completa y sin `type`, si no hay clasificador). */
export function extractDocument(url: string, image: Blob, type: DocumentType | null, signal?: AbortSignal): Promise<ProcessResult> {
  return postImage<ProcessResult>(url, image, signal, type ? { tipo: type } : {});
}

/** Pregunta qué documentos hay en la foto y dónde está cada uno. */
export async function classifyPhoto(url: string, image: Blob, signal?: AbortSignal): Promise<DetectedDocument[]> {
  return (await postImage<{ documentos: DetectedDocument[] }>(url, image, signal)).documentos;
}

async function postImage<T>(url: string, image: Blob, signal?: AbortSignal, fields: Record<string, string> = {}): Promise<T> {
  const form = new FormData();
  for (const [name, value] of Object.entries(fields)) form.append(name, value);
  form.append("file", image, image.type === "application/pdf" ? "documento.pdf" : "documento.jpg");

  const timeout = AbortSignal.timeout(TIMEOUT_MS);
  const combined = signal ? AbortSignal.any([signal, timeout]) : timeout;

  let response: Response;
  try {
    response = await fetch(url, {
      method: "POST",
      body: form,
      signal: combined,
      cache: "no-store",
      credentials: "same-origin",
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
        "X-XSRF-TOKEN": xsrfToken(),
      },
    });
  } catch (error) {
    if (timeout.aborted) throw new ApiError("La lectura tardó demasiado. Revisa tu conexión e inténtalo de nuevo.");
    if (signal?.aborted) throw error;
    throw new ApiError("No pudimos conectar con el servicio. Revisa tu conexión e inténtalo de nuevo.");
  }

  if (!response.ok) {
    let detail = "";
    try {
      const body = await response.json();
      // `detail`: errores de Laravel o de la API de OCR; `message`: validación de Laravel (422).
      detail = typeof body?.detail === "string" ? body.detail : typeof body?.message === "string" ? body.message : "";
    } catch {
      /* respuesta sin JSON */
    }
    const fallback =
      response.status === 401 ? "Tu sesión terminó. Recarga la página y vuelve a entrar." :
      response.status === 419 ? "La página expiró. Recárgala e inténtalo de nuevo." :
      response.status === 413 ? "La foto es demasiado pesada." :
      response.status >= 500 ? "El servicio tuvo un problema al leer la foto." :
      "No pudimos procesar la foto.";
    // En estos dos el detalle viene de Laravel, en inglés.
    throw new ApiError([401, 419].includes(response.status) ? fallback : detail || fallback, response.status);
  }
  return (await response.json()) as T;
}

/** Reduce la foto a un tamaño razonable y la re-codifica como JPEG (respeta la orientación EXIF). */
export async function normalizePhoto(source: Blob, maxSide = 2400): Promise<Blob> {
  const bitmap = await createImageBitmap(source, { imageOrientation: "from-image" });
  const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
  const width = Math.round(bitmap.width * scale);
  const height = Math.round(bitmap.height * scale);
  const canvas = document.createElement("canvas");
  canvas.width = width;
  canvas.height = height;
  canvas.getContext("2d")!.drawImage(bitmap, 0, 0, width, height);
  bitmap.close();
  return new Promise((resolve, reject) =>
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error("No se pudo preparar la foto."))), "image/jpeg", 0.92),
  );
}
