<?php

namespace App\Http\Controllers;

use App\Models\DocumentScan;
use App\Services\RadException;
use App\Services\RadReader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Escáner: muestra la página y manda a leer cada foto.
 * Lee RAD si está configurado; si no, la API de OCR. El resultado se guarda en `document_scans`,
 * a nombre de quien escaneó, y se regresa al navegador.
 */
class ScanController extends Controller
{
    /** Lo que sabe leer la API de OCR. */
    private const OCR_TYPES = ['ine', 'pasaporte', 'acta_nacimiento', 'acta_defuncion', 'licencia_conducir', 'caratula_bancaria'];

    public function create(): Response
    {
        $rad = RadReader::enabled();

        return Inertia::render('Escaner', [
            'classifies' => ClassifyController::enabled(),
            'readable' => $rad ? array_keys(RadReader::ENDPOINTS) : self::OCR_TYPES,
            // El OCR lee en el procesador de su servidor, de uno en uno. RAD casi todo el tiempo espera a Google.
            'parallel' => $rad ? 3 : 1,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(
            [
                'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
                // Lo que dijo el clasificador. Solo lo usa RAD, que tiene un endpoint por tipo.
                'tipo' => ['nullable', Rule::in(array_keys(RadReader::ENDPOINTS))],
            ],
            [
                'file.required' => 'No llegó ninguna foto.',
                'file.file' => 'No llegó ninguna foto.',
                'file.mimes' => 'Solo se aceptan fotos (JPG, PNG, WEBP) o PDF.',
                'file.max' => 'La foto es demasiado pesada (máximo 10 MB).',
            ],
        );

        if (! RadReader::enabled()) {
            return $this->readWithOcr($request->file('file'));
        }

        try {
            $result = app(RadReader::class)->read($request->file('file'), $request->input('tipo'));
        } catch (RadException $e) {
            return $this->error($e->getMessage(), $e->getCode());
        }

        return $this->saved($result);
    }

    private function readWithOcr(UploadedFile $file): JsonResponse
    {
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

        return $this->saved($result);
    }

    private function saved(array $result): JsonResponse
    {
        DocumentScan::fromApiResult($result)->user()->associate(auth()->user())->save();

        return response()->json($result);
    }

    private function error(string $detail, int $status): JsonResponse
    {
        return response()->json(['detail' => $detail], $status);
    }
}
