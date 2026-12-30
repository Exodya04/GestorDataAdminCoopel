<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Lee un documento con RAD (document_ai): un endpoint por tipo de documento.
 * La respuesta se traduce al contrato del OCR (`ProcessResult` en resources/js/Escaner/types.ts),
 * que es el que ya entienden el escáner, el panel y los escaneos guardados.
 */
class RadReader
{
    /** Tipo de documento => endpoint de RAD. */
    public const ENDPOINTS = [
        'ine' => 'procesa_ine',
        'pasaporte' => 'procesa_pasaporte',
        'acta_nacimiento' => 'procesa_acta_nacimiento',
        'acta_defuncion' => 'procesa_acta_defuncion',
        'certificado_defuncion' => 'procesa_certificado_defuncion',
        'licencia_conducir' => 'procesa_licencia',
        'caratula_bancaria' => 'procesa_caratula_bancaria',
    ];

    /** Sin tipo (un PDF no pasa por el clasificador) se empieza por aquí: si no es, RAD dice qué era. */
    private const FIRST_GUESS = 'acta_nacimiento';

    private const PROCESSED = [200, 210, 211, 212];

    private const BLANK_PAGE = 221;

    private const IS_INE_BACK = 228;

    /** El documento no es del tipo que atiende ese endpoint. */
    private const WRONG_TYPE = [220, 225, 226, 227, 230, 231, 232, 233, 234];

    /** Problemas del archivo, no de la foto: no hay nada que guardar. */
    private const BAD_FILE = [
        222 => 'El archivo está dañado o incompleto. Elige otro.',
        223 => 'El PDF tiene contraseña. Quítasela y vuelve a intentarlo.',
        224 => 'El PDF tiene demasiadas páginas. Envía solo las del documento.',
    ];

    /** Nombre de cada dato para la persona. Lo que no está aquí no se reconoce como campo en los textos de RAD. */
    private const LABELS = [
        'nombre' => 'nombre',
        'nombres' => 'nombre',
        'nombre_completo' => 'nombre completo',
        'primer_apellido' => 'primer apellido',
        'segundo_apellido' => 'segundo apellido',
        'apellido_paterno' => 'apellido paterno',
        'apellido_materno' => 'apellido materno',
        'fecha_nacimiento' => 'fecha de nacimiento',
        'fecha_defuncion' => 'fecha de defunción',
        'fecha_registro' => 'fecha de registro',
        'fecha_expedicion' => 'fecha de expedición',
        'fecha_vencimiento' => 'fecha de caducidad',
        'fecha_documento' => 'fecha del documento',
        'vigencia' => 'vigencia',
        'antiguedad' => 'antigüedad',
        'sexo' => 'sexo',
        'edad' => 'edad',
        'estado_civil' => 'estado civil',
        'nacionalidad' => 'nacionalidad',
        'curp' => 'CURP',
        'rfc' => 'RFC',
        'clabe' => 'CLABE',
        'clave_elector' => 'clave de elector',
        'domicilio' => 'domicilio',
        'seccion' => 'sección',
        'anio_registro' => 'año de registro',
        'numero_pasaporte' => 'número de pasaporte',
        'pais_emisor' => 'país emisor',
        'autoridad_expedidora' => 'autoridad',
        'lugar_nacimiento' => 'lugar de nacimiento',
        'lugar_defuncion' => 'lugar de defunción',
        'hora_defuncion' => 'hora de defunción',
        'causas_defuncion' => 'causas de la defunción',
        'progenitor_1_nombre' => 'nombre del progenitor 1',
        'progenitor_1_curp' => 'CURP del progenitor 1',
        'progenitor_1_nacionalidad' => 'nacionalidad del progenitor 1',
        'progenitor_2_nombre' => 'nombre del progenitor 2',
        'progenitor_2_curp' => 'CURP del progenitor 2',
        'progenitor_2_nacionalidad' => 'nacionalidad del progenitor 2',
        'conyuge_nombre' => 'cónyuge',
        'declarante_nombre' => 'declarante',
        'declarante_parentesco' => 'parentesco del declarante',
        'informante_nombre' => 'informante',
        'informante_parentesco' => 'parentesco del informante',
        'certificante_nombre' => 'certificante',
        'certificante_cedula' => 'cédula del certificante',
        'folio' => 'folio',
        'folio_certificado_defuncion' => 'folio del certificado de defunción',
        'entidad_registro' => 'entidad de registro',
        'municipio_registro' => 'municipio de registro',
        'oficialia' => 'oficialía',
        'libro' => 'libro',
        'numero_acta' => 'número de acta',
        'identificador_electronico' => 'identificador electrónico',
        'numero_licencia' => 'número de licencia',
        'tipo' => 'tipo',
        'entidad' => 'entidad',
        'titular' => 'titular',
        'banco' => 'banco',
        'numero_cuenta' => 'número de cuenta',
        'tipo_cuenta' => 'tipo de cuenta',
        'mrz' => 'zona de lectura (MRZ)',
    ];

    /** Sin dirección o sin llave, el escáner lee con el OCR. */
    public static function enabled(): bool
    {
        return filled(config('services.rad.url')) && filled(config('services.rad.key'));
    }

    /**
     * @return array<string, mixed> resultado con la forma de `ProcessResult`
     *
     * @throws RadException
     */
    public function read(UploadedFile $file, ?string $type = null): array
    {
        $deadline = microtime(true) + config('services.rad.timeout');
        $type ??= self::FIRST_GUESS;
        $endpoint = self::ENDPOINTS[$type];
        $answer = $this->send($file, $endpoint, $deadline);

        // No era de ese tipo, pero RAD reconoció cuál es: se lee una vez más, ahora donde corresponde.
        $actual = $this->typeOf($answer);
        if (in_array($answer['codigo'], self::WRONG_TYPE, true) && $actual && $actual !== $type) {
            $type = $actual;
            $endpoint = self::ENDPOINTS[$type];
            $answer = $this->send($file, $endpoint, $deadline);
        }
        if ($answer['codigo'] === self::IS_INE_BACK) {
            $endpoint = 'procesa_ine_atras';
            $answer = $this->send($file, $endpoint, $deadline);
        }

        if (isset(self::BAD_FILE[$answer['codigo']])) {
            throw new RadException(self::BAD_FILE[$answer['codigo']], 422);
        }

        return $this->translate($answer, $type, $endpoint);
    }

    /** @return array<string, mixed> */
    private function send(UploadedFile $file, string $endpoint, float $deadline): array
    {
        try {
            $response = $this->post($file, $endpoint, $deadline);
            // Un 502 es pasajero (falló el motor de lectura): RAD pide reintentar con el mismo archivo.
            if ($response->status() === 502) {
                $response = $this->post($file, $endpoint, $deadline);
            }
        } catch (ConnectionException $e) {
            Log::warning('RAD sin respuesta', ['endpoint' => $endpoint, 'error' => $e->getMessage()]);

            throw new RadException('El servicio de lectura no está disponible. Inténtalo en unos minutos.', 503);
        }

        if ($response->status() === 429) {
            throw new RadException('Hay muchas lecturas en este momento. Espera un minuto e inténtalo de nuevo.', 503);
        }

        $answer = $response->json();
        if (! $response->successful() || ! is_array($answer) || ! is_int($answer['codigo'] ?? null)) {
            // Aquí caen la llave inválida o una llamada mal hecha: es configuración nuestra y no le sirve a la persona.
            Log::warning('RAD no pudo con el documento', [
                'endpoint' => $endpoint, 'http' => $response->status(), 'estado' => $answer['estado'] ?? null,
            ]);

            throw new RadException('El servicio tuvo un problema al leer la foto.', 502);
        }

        return $answer;
    }

    private function post(UploadedFile $file, string $endpoint, float $deadline): Response
    {
        return Http::timeout(max(5, (int) ceil($deadline - microtime(true))))
            ->acceptJson()
            ->withHeaders(['X-API-Key' => config('services.rad.key')])
            ->attach('image', $file->getContent(), 'documento.'.$file->extension(), ['Content-Type' => $file->getMimeType()])
            ->post(rtrim(config('services.rad.url'), '/')."/{$endpoint}/");
    }

    /** Tipo que reconoció el clasificador de RAD, con el nombre que usa el escáner. */
    private function typeOf(array $answer): ?string
    {
        $category = (string) ($answer['clasificacion']['categoria'] ?? '');
        $type = $category === 'licencia' ? 'licencia_conducir' : $category;

        return isset(self::ENDPOINTS[$type]) ? $type : null;
    }

    private function translate(array $answer, string $type, string $endpoint): array
    {
        $back = $endpoint === 'procesa_ine_atras';
        $recognized = in_array($answer['codigo'], self::PROCESSED, true);
        $data = [];
        $issues = [];

        if ($recognized) {
            $data = match (true) {
                $back => $this->ineBack($answer['atras']['mrz'] ?? []),
                $type === 'ine' => $this->ineFront($answer),
                $type === 'pasaporte' => $this->passport($answer),
                default => $this->procedure($answer),
            };
            $issues = $this->issues($answer, $type);
        }
        $legible = $this->hasMainData($data, $type, $back);

        return [
            'status' => ! $legible ? 'rechazado' : ($issues ? 'con_observaciones' : 'ok'),
            'backend' => 'rad',
            'blur' => null,
            'quality' => null,
            'classification' => [
                'document_type' => $recognized ? $type : 'desconocido',
                'side' => $recognized && $type === 'ine' ? ($back ? 'reverso' : 'anverso') : 'no_aplica',
                'is_legible' => $legible,
                'reason' => $answer['estado'] ?? '',
            ],
            'data' => $legible ? $data : null,
            'issues' => $legible ? $issues : [],
            // Se guarda sin cifrar en `document_scans.message`: nunca lleva datos del documento.
            'message' => match (true) {
                $legible && $issues => 'Leímos el documento, pero hay datos que conviene revisar.',
                $legible => 'Leímos los datos del documento.',
                $recognized => 'Reconocimos el documento, pero no alcanzamos a leer sus datos principales. Toma una foto más cerca, solo de este documento.',
                $answer['codigo'] === self::BLANK_PAGE => 'No se alcanza a leer nada en la foto. Toma otra con más luz y más cerca.',
                default => 'No alcanzamos a reconocer el documento. Toma una foto más cerca, solo de este documento.',
            },
            'rad' => [
                'codigo' => $answer['codigo'],
                'estado' => $answer['estado'] ?? '',
                'endpoint' => $endpoint,
                'coincidencias' => $answer['validacion']['coincidencias'] ?? [],
            ],
        ];
    }

    private function ineFront(array $answer): array
    {
        $front = $answer['frente'] ?? [];
        $data = array_intersect_key($front, array_flip([
            'apellido_paterno', 'apellido_materno', 'nombre', 'fecha_nacimiento', 'sexo', 'curp',
            'clave_elector', 'seccion', 'anio_registro', 'vigencia',
        ]));

        $address = $front['domicilio'] ?? [];
        $parts = array_filter([
            $address['calle_numero'] ?? null,
            $address['colonia'] ?? null,
            trim(($address['codigo_postal'] ?? '').' '.($address['municipio_delegacion'] ?? '')),
            $address['estado'] ?? null,
        ]);
        if ($parts) {
            $data['domicilio'] = implode(', ', $parts);
        }
        // Un PDF puede traer también el reverso.
        if ($lines = $answer['atras']['mrz']['lineas'] ?? null) {
            $data['mrz'] = $lines;
        }

        return $data;
    }

    /** Los datos de la MRZ solo son de fiar si cuadran sus dígitos de control. */
    private function ineBack(array $mrz): array
    {
        $data = isset($mrz['lineas']) ? ['mrz' => $mrz['lineas']] : [];
        if ($mrz['integra'] ?? false) {
            $data += array_intersect_key($mrz, array_flip([
                'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'sexo', 'seccion', 'vigencia',
            ]));
            if (isset($mrz['nombres'])) {
                $data['nombre'] = $mrz['nombres'];
            }
        }

        return $data;
    }

    private function passport(array $answer): array
    {
        $read = $answer['datos'] ?? [];
        $mrz = $answer['mrz'] ?? [];
        $reliable = $mrz['integra'] ?? false;

        return array_filter([
            'apellidos' => trim(($read['apellido_paterno'] ?? '').' '.($read['apellido_materno'] ?? '')),
            'nombres' => $read['nombres'] ?? null,
            'numero_pasaporte' => $read['numero_pasaporte'] ?? null,
            'nacionalidad' => $read['nacionalidad_traducida'] ?? $read['nacionalidad'] ?? null,
            'fecha_nacimiento' => $read['fecha_nacimiento'] ?? null,
            // La M impresa puede ser «mujer» o «masculino»; en la MRZ siempre es masculino.
            'sexo' => $reliable ? ($mrz['sexo'] ?? null) : ($read['sexo'] ?? null),
            'lugar_nacimiento' => $read['lugar_nacimiento'] ?? null,
            'fecha_expedicion' => $read['fecha_expedicion'] ?? null,
            'fecha_caducidad' => $read['fecha_vencimiento'] ?? null,
            'autoridad' => $read['autoridad_expedidora'] ?? null,
            'curp' => $read['curp'] ?? null,
            'codigo_pais_emisor' => $reliable ? ($mrz['pais_emisor'] ?? null) : ($read['pais_emisor'] ?? null),
            'mrz_linea_1' => $mrz['lineas'][0] ?? null,
            'mrz_linea_2' => $mrz['lineas'][1] ?? null,
        ], fn ($value) => filled($value));
    }

    /** Actas, certificado, licencia y carátula: `datos` ya usa los nombres del escáner. */
    private function procedure(array $answer): array
    {
        $data = $answer['datos'] ?? [];
        unset($data['no_impresos']);

        // Una M sola puede ser «mujer» o «masculino». La CURP lo aclara; sin ella se muestra como está impresa.
        if (strtoupper($data['sexo'] ?? '') === 'M') {
            $code = strtoupper(substr($data['curp'] ?? '', 10, 1));
            $data['sexo'] = in_array($code, ['H', 'M'], true) ? $code : 'M (como está impreso)';
        }
        foreach ($answer['validacion']['coincidencias'] ?? [] as $check) {
            if (str_starts_with($check, 'vigencia (permanente')) {
                $data['vigencia'] = 'Permanente';
            }
        }

        return $data;
    }

    /** Sin estos datos la lectura no sirve: suele ser una credencial muy chica en la foto, y lo demás sale mal. */
    private function hasMainData(array $data, string $type, bool $back): bool
    {
        $anyOf = match (true) {
            $back => ['mrz'],
            $type === 'ine' => ['curp'],
            $type === 'pasaporte' => ['numero_pasaporte'],
            $type === 'licencia_conducir' => ['nombre_completo', 'curp'],
            $type === 'caratula_bancaria' => ['titular', 'clabe'],
            default => ['nombres', 'primer_apellido', 'curp'],
        };

        return array_intersect_key($data, array_flip($anyOf)) !== [];
    }

    /**
     * Lo que no cuadró, cada cosa junto a su dato. Las discrepancias son errores; lo demás, avisos.
     *
     * @return list<array{field: string, code: string, message: string, severity: string}>
     */
    private function issues(array $answer, string $type): array
    {
        $issues = [];
        foreach ($answer['validacion']['discrepancias'] ?? [] as $text) {
            $issues[] = $this->issue($text, 'discrepancia', 'error', $type);
        }
        foreach ($answer['avisos'] ?? [] as $text) {
            $issues[] = $this->issue($text, 'aviso', 'warning', $type);
        }

        foreach ($answer['validacion']['sin_verificar'] ?? [] as $text) {
            // El frente solo nunca trae MRZ, y «todas las comprobaciones» repite que la MRZ salió mal.
            if ($text === 'MRZ completa (no se extrajo)' || str_starts_with($text, 'todas las comprobaciones')) {
                continue;
            }
            foreach ($this->unverified($text, $type) as $issue) {
                // Si ese dato ya tiene un aviso, este solo es su consecuencia.
                if (! in_array($issue['field'], array_column($issues, 'field'), true)) {
                    $issues[] = $issue;
                }
            }
        }

        return $issues;
    }

    /** @return list<array{field: string, code: string, message: string, severity: string}> */
    private function unverified(string $text, string $type): array
    {
        // «fechas (a <= b): a no se pudo leer; b …»: el aviso va en cada fecha que faltó.
        if (preg_match('/^fechas \(.+?\): (.+)$/u', $text, $m)) {
            return array_map(fn (string $part) => $this->issue(
                preg_replace('/^(\w+) (.+)$/u', '$1 ($2)', trim($part)), 'sin_verificar', 'warning', $type,
            ), explode(';', $m[1]));
        }

        return [$this->issue($text, 'sin_verificar', 'warning', $type)];
    }

    /** Separa el dato del que habla un texto de RAD y lo deja en palabras de la persona. */
    private function issue(string $text, string $code, string $severity, string $type): array
    {
        $text = preg_replace('/^(datos|frente)\./u', '', $text);
        $field = preg_match('/^\w+/u', $text, $m) ? strtolower($m[0]) : '';
        $known = isset(self::LABELS[$field]);
        $detail = $known ? ltrim(substr($text, strlen($field))) : $text;

        return [
            'field' => $known ? $this->screenField($field, $type) : 'documento',
            'code' => $code,
            'message' => $this->readable($known ? $this->explain($field, $detail, $code) : preg_replace('/^fechas: /u', '', $text)),
            'severity' => $severity,
        ];
    }

    /** `$detail` es el texto de RAD sin el nombre del dato. */
    private function explain(string $field, string $detail, string $code): string
    {
        if ($field === 'mrz') {
            return 'La zona de lectura (MRZ) no se leyó bien, así que no pudimos comprobar los datos contra ella.';
        }
        // «clabe contra el banco impreso (motivo)»
        if (preg_match('/^(contra [^(]+) \((.+)\)$/u', $detail, $m)) {
            return "No se pudo comprobar {$m[1]}: {$m[2]}";
        }
        // «fecha_nacimiento (CURP): anverso 'a' vs 'b'», «clave_elector vs CURP (iniciales): anverso …»
        if (preg_match("/^(.*): (?:anverso|hoja de datos) '(.*)' vs '(.*)'$/u", $detail, $m)) {
            return "No coincide con {$this->source($m[1])}: en el dato impreso se leyó '{$m[2]}' y ahí '{$m[3]}'";
        }
        if ($code === 'sin_verificar') {
            return match (true) {
                str_contains($detail, 'no la trae impresa') => 'El documento no trae impreso este dato',
                str_contains($detail, 'no existe en el calendario') => 'La fecha no existe en el calendario',
                (bool) preg_match("/no se pudo leer|no se leyó|ilegible|'ausente'|\\(mide 0 /u", $detail) => 'No se pudo leer en la foto',
                (bool) preg_match('/\(mide |formato inválido/u', $detail) => 'No se leyó completo o no tiene la forma correcta',
                (bool) preg_match('/^(?:\([^)]*\))?: (.+)$/u', $detail, $m) => $m[1],
                default => 'No se pudo comprobar',
            };
        }
        // «nombre='x' no aparece literal en el texto leído»
        if (preg_match("/^='(.*)' no aparece literal/u", $detail)) {
            return 'Este dato no se ve tal cual en el documento. Compruébalo';
        }

        // «curp: explicación», «nombre (curp): explicación»
        return preg_replace('/^(?:\([^)]*\))?: /u', '', $detail);
    }

    private function source(string $detail): string
    {
        return match (true) {
            str_contains(strtoupper($detail), 'CURP') => 'la CURP',
            str_contains($detail, 'clave_elector') => 'la clave de elector',
            str_contains($detail, 'nombre') => 'el nombre',
            default => 'la zona de lectura (MRZ)',
        };
    }

    /** Cambia los nombres internos (`fecha_nacimiento`) por palabras, empieza con mayúscula y cierra con punto. */
    private function readable(string $message): string
    {
        $message = preg_replace_callback(
            '/\b[a-z]+(?:_[a-z0-9]+)+\b/u',
            fn (array $m) => self::LABELS[$m[0]] ?? str_replace('_', ' ', $m[0]),
            $message,
        );

        return rtrim(mb_strtoupper(mb_substr($message, 0, 1)).mb_substr($message, 1), '.').'.';
    }

    /** Dónde se muestra el dato en la ficha, cuando no se llama igual que en RAD. */
    private function screenField(string $field, string $type): string
    {
        $names = match ($type) {
            'ine' => [],
            'pasaporte' => [
                'apellido_paterno' => 'apellidos',
                'apellido_materno' => 'apellidos',
                'nombre' => 'nombres',
                'fecha_vencimiento' => 'fecha_caducidad',
                'autoridad_expedidora' => 'autoridad',
                'pais_emisor' => 'codigo_pais_emisor',
                'mrz' => 'mrz_linea_1',
            ],
            // «nombre (curp)» habla del nombre completo.
            'licencia_conducir' => ['nombre' => 'nombre_completo'],
            default => ['nombre' => 'nombres'],
        };

        return $names[$field] ?? $field;
    }
}
