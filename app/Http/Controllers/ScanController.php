<?php

namespace App\Http\Controllers;

use App\Models\DocumentScan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Escáner público (sin login): muestra la página y reenvía cada foto a la API de OCR.
 * El resultado se guarda en `document_scans` y se regresa tal cual al navegador.
 */
class ScanController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Escaner', ['classifies' => ClassifyController::enabled()]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(
            ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240']],
            [
                'file.required' => 'No llegó ninguna foto.',
                'file.file' => 'No llegó ninguna foto.',
                'file.mimes' => 'Solo se aceptan fotos (JPG, PNG, WEBP) o PDF.',
                'file.max' => 'La foto es demasiado pesada (máximo 10 MB).',
            ],
        );

        $file = $request->file('file');
        $url = rtrim(config('services.ocr.url'), '/').'/v1/documents/extract';

        try {
            $response = Http::timeout(config('services.ocr.timeout'))
                ->acceptJson()
                ->attach('file', $file->getContent(), $file->getClientOriginalName() ?: 'documento', [
                    'Content-Type' => $file->getMimeType(),
                ])
                ->post($url);
        } catch (ConnectionException $e) {
            Log::warning('API de OCR sin respuesta', ['error' => $e->getMessage()]);

            return $this->error('El servicio de lectura no está disponible. Inténtalo en unos minutos.', 503);
        }

        if ($response->failed()) {
            // Los 4xx de la API traen un `detail` pensado para la persona (archivo ilegible, muy pesado...).
            $detail = $response->clientError() ? $response->json('detail') : null;

            return $this->error(
                is_string($detail) && $detail !== '' ? $detail : 'El servicio tuvo un problema al leer la foto.',
                $response->clientError() ? $response->status() : 502,
            );
        }

        $result = $response->json();
        if (! is_array($result) || ! in_array($result['status'] ?? null, DocumentScan::STATUSES, true)) {
            Log::warning('Respuesta inesperada de la API de OCR');

            return $this->error('El servicio respondió algo que no esperábamos.', 502);
        }

        DocumentScan::fromApiResult($result)->save();

        return response()->json($result);
    }

    private function error(string $detail, int $status): JsonResponse
    {
        return response()->json(['detail' => $detail], $status);
    }
}
