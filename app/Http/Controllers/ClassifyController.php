<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Paso previo al OCR: pregunta al clasificador (clasificador-seguimiento) qué documentos hay en la foto
 * y dónde está cada uno. No guarda nada: el navegador recorta cada documento y lo manda a ScanController.
 */
class ClassifyController extends Controller
{
    /** Sin dirección o sin llave el escáner sigue como antes: la foto completa va directo al OCR. */
    public static function enabled(): bool
    {
        return filled(config('services.clasificador.url')) && filled(config('services.clasificador.key'));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(self::enabled(), 404);

        $request->validate(
            ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240']],
            [
                'file.required' => 'No llegó ninguna foto.',
                'file.file' => 'No llegó ninguna foto.',
                'file.mimes' => 'Solo se aceptan fotos (JPG, PNG, WEBP).',
                'file.max' => 'La foto es demasiado pesada (máximo 10 MB).',
            ],
        );

        $file = $request->file('file');

        try {
            $response = Http::timeout(config('services.clasificador.timeout'))
                ->acceptJson()
                ->withHeaders(['X-API-Key' => config('services.clasificador.key')])
                ->attach('foto', $file->getContent(), 'foto.'.$file->extension(), ['Content-Type' => $file->getMimeType()])
                ->post(rtrim(config('services.clasificador.url'), '/').'/clasifica');
        } catch (ConnectionException $e) {
            Log::warning('Clasificador sin respuesta', ['error' => $e->getMessage()]);

            return $this->error('El servicio que identifica los documentos no está disponible. Inténtalo en unos minutos.', 503);
        }

        // Solo estos dos hablan de la foto; un 401, por ejemplo, es configuración nuestra y no le sirve a la persona.
        if (in_array($response->status(), [400, 413], true) && is_string($response->json('detail'))) {
            return $this->error($response->json('detail'), $response->status());
        }

        $documents = $response->successful() ? $response->json('documentos') : null;
        if (! is_array($documents)) {
            Log::warning('El clasificador no pudo con la foto', ['status' => $response->status()]);

            return $this->error('No pudimos identificar los documentos de la foto. Inténtalo de nuevo.', 502);
        }

        return response()->json(['documentos' => $documents]);
    }

    private function error(string $detail, int $status): JsonResponse
    {
        return response()->json(['detail' => $detail], $status);
    }
}
