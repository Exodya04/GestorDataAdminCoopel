<?php

namespace Tests\Feature;

use App\Models\DocumentScan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RadScanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.rad.url' => 'http://rad.test/', 'services.rad.key' => 'rad_llave-de-prueba', 'services.ocr.url' => 'http://ocr.test']);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    private function scan(?string $type = null, ?UploadedFile $file = null): TestResponse
    {
        return $this->post('/escaner/extraer', array_filter([
            'file' => $file ?? UploadedFile::fake()->image('foto.jpg'), 'tipo' => $type,
        ]), ['Accept' => 'application/json']);
    }

    /** Respuesta de RAD con datos ficticios. */
    private function answer(int $code, array $rest = [], array $validation = []): array
    {
        return $rest + [
            'codigo' => $code, 'estado' => 'ESTADO', 'mensaje' => 'Mensaje de RAD.',
            'validacion' => $validation + ['ok' => true, 'completo' => true, 'coincidencias' => [], 'discrepancias' => [], 'sin_verificar' => []],
            'avisos' => [],
        ];
    }

    private function wrongType(int $code, string $category): array
    {
        return ['codigo' => $code, 'estado' => 'NO_ES', 'mensaje' => 'No es.', 'clasificacion' => ['categoria' => $category]];
    }

    /** @return array<string, string> mensaje de cada campo */
    private function messages(TestResponse $response): array
    {
        return array_column($response->json('issues'), 'message', 'field');
    }

    public static function endpoints(): array
    {
        return [
            ['acta_nacimiento', 'procesa_acta_nacimiento', ['nombres' => 'EVA']],
            ['acta_defuncion', 'procesa_acta_defuncion', ['nombres' => 'EVA']],
            ['certificado_defuncion', 'procesa_certificado_defuncion', ['nombres' => 'Eva', 'causas_defuncion' => ['Una', 'Dos']]],
            ['licencia_conducir', 'procesa_licencia', ['nombre_completo' => 'EVA FICTICIA']],
            ['caratula_bancaria', 'procesa_caratula_bancaria', ['titular' => 'EVA FICTICIA']],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_cada_tipo_va_a_su_endpoint_con_la_llave_y_se_guarda(string $type, string $endpoint, array $data): void
    {
        Http::fake(["rad.test/{$endpoint}/" => Http::response($this->answer(200, ['datos' => $data]))]);

        $response = $this->scan($type)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('classification.document_type', $type)
            ->assertDontSee('llave-de-prueba');
        $this->assertSame($data, $response->json('data'));

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request) => $request->url() === "http://rad.test/{$endpoint}/"
            && $request->hasHeader('X-API-Key', 'rad_llave-de-prueba') && $request->hasFile('image'));
        $this->assertSame($type, DocumentScan::sole()->document_type);
    }

    public function test_el_frente_de_una_ine_queda_leido_aunque_falte_el_reverso(): void
    {
        Http::fake(['rad.test/procesa_ine/' => Http::response($this->answer(212, [
            'frente' => [
                'nombre' => 'EVA', 'curp' => 'XXXX000000MXXXXX00', 'formato_credencial' => 'nuevo', 'no_impresos' => ['estado_clave'],
                'domicilio' => ['calle_numero' => 'CALLE 1', 'colonia' => 'CENTRO', 'codigo_postal' => '44100', 'municipio_delegacion' => 'GUADALAJARA', 'estado' => 'JAL'],
            ],
            'atras' => [],
        ], ['completo' => false, 'sin_verificar' => ['MRZ completa (no se extrajo)']]))]);

        $this->scan('ine')
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('classification.side', 'anverso')
            ->assertJsonPath('issues', [])
            ->assertJsonPath('data', [
                'nombre' => 'EVA', 'curp' => 'XXXX000000MXXXXX00', 'domicilio' => 'CALLE 1, CENTRO, 44100 GUADALAJARA, JAL',
            ]);
    }

    public function test_una_ine_sin_curp_pide_otra_foto_y_no_muestra_lo_mal_leido(): void
    {
        Http::fake(['rad.test/procesa_ine/' => Http::response($this->answer(212, ['frente' => ['nombre' => 'LAMPLO']], [
            'sin_verificar' => ["CURP (formato inválido: 'ausente')"],
        ]))]);

        $this->scan('ine')->assertJsonPath('status', 'rechazado')->assertJsonPath('data', null)->assertDontSee('LAMPLO');
    }

    public function test_el_reverso_de_una_ine_se_lee_en_su_endpoint(): void
    {
        Http::fake([
            'rad.test/procesa_ine/' => Http::response(['codigo' => 228, 'estado' => 'ES_REVERSO_INE', 'mensaje' => '', 'clasificacion' => ['categoria' => 'ine']]),
            'rad.test/procesa_ine_atras/' => Http::response($this->answer(200, ['atras' => ['mrz' => [
                'lineas' => ['UNO', 'DOS', 'TRES'], 'integra' => true, 'nombres' => 'EVA', 'apellido_paterno' => 'FICTICIA', 'cic' => '1',
            ]]])),
        ]);

        $this->scan('ine')
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('classification.side', 'reverso')
            ->assertJsonPath('data', ['mrz' => ['UNO', 'DOS', 'TRES'], 'apellido_paterno' => 'FICTICIA', 'nombre' => 'EVA']);
    }

    public function test_una_mrz_danada_no_se_usa_como_dato(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['codigo' => 228, 'estado' => 'ES_REVERSO_INE', 'mensaje' => ''])
            ->push($this->answer(210, ['atras' => ['mrz' => ['lineas' => ['UNO'], 'integra' => false, 'nombres' => 'EVV']]], [
                'discrepancias' => ['MRZ corrupta: fallan los dígitos de control de compuesto'],
            ]))]);

        $response = $this->scan('ine')->assertJsonPath('status', 'con_observaciones')->assertJsonPath('data', ['mrz' => ['UNO']]);
        $this->assertStringContainsString('no se leyó bien', $this->messages($response)['mrz']);
    }

    public function test_el_pasaporte_usa_los_nombres_de_campo_del_escaner(): void
    {
        Http::fake(['rad.test/procesa_pasaporte/' => Http::response($this->answer(210, [
            'datos' => [
                'apellido_paterno' => 'FICTICIA', 'apellido_materno' => 'PRUEBA', 'nombres' => 'EVA', 'numero_pasaporte' => 'X1',
                'nacionalidad_traducida' => 'Mexicana', 'sexo' => 'M', 'fecha_vencimiento' => '2032-01-01', 'pais_emisor' => 'Estados Unidos Mexicanos',
            ],
            'mrz' => ['lineas' => ['L1', 'L2'], 'integra' => true, 'sexo' => 'F', 'pais_emisor' => 'MEX'],
        ], ['discrepancias' => ["fecha_vencimiento (MRZ): hoja de datos '2032-01-01' vs '2032-02-01'"]]))]);

        $response = $this->scan('pasaporte')
            ->assertJsonPath('data.apellidos', 'FICTICIA PRUEBA')
            ->assertJsonPath('data.sexo', 'F')
            ->assertJsonPath('data.codigo_pais_emisor', 'MEX')
            ->assertJsonPath('data.fecha_caducidad', '2032-01-01')
            ->assertJsonPath('data.mrz_linea_2', 'L2');
        $this->assertSame(
            "No coincide con la zona de lectura (MRZ): en el dato impreso se leyó '2032-01-01' y ahí '2032-02-01'.",
            $this->messages($response)['fecha_caducidad'],
        );
    }

    public function test_si_era_otro_documento_se_lee_en_el_endpoint_correcto(): void
    {
        Http::fake([
            'rad.test/procesa_acta_defuncion/' => Http::response($this->wrongType(231, 'certificado_defuncion')),
            'rad.test/procesa_certificado_defuncion/' => Http::response($this->answer(200, ['datos' => ['nombres' => 'Eva']])),
        ]);

        $this->scan('acta_defuncion')->assertJsonPath('status', 'ok')->assertJsonPath('classification.document_type', 'certificado_defuncion');
        Http::assertSentCount(2);
    }

    public function test_un_pdf_sin_tipo_tambien_encuentra_su_endpoint(): void
    {
        Http::fake([
            'rad.test/procesa_acta_nacimiento/' => Http::response($this->wrongType(230, 'licencia')),
            'rad.test/procesa_licencia/' => Http::response($this->answer(200, ['datos' => ['nombre_completo' => 'EVA']])),
        ]);

        $this->scan(null, UploadedFile::fake()->create('x.pdf', 20, 'application/pdf'))
            ->assertJsonPath('classification.document_type', 'licencia_conducir');
    }

    public function test_un_documento_que_no_se_reconoce_se_rechaza_sin_insistir(): void
    {
        Http::fake(['*' => Http::response($this->wrongType(234, 'otro'))]);

        $this->scan('caratula_bancaria')
            ->assertOk()->assertJsonPath('status', 'rechazado')->assertJsonPath('classification.document_type', 'desconocido');
        Http::assertSentCount(1);
    }

    public function test_un_codigo_desconocido_se_trata_como_no_leido(): void
    {
        Http::fake(['*' => Http::response($this->answer(299, ['datos' => ['nombres' => 'EVA']]))]);

        $this->scan('acta_nacimiento')->assertJsonPath('status', 'rechazado')->assertJsonPath('data', null);
    }

    public function test_los_avisos_quedan_junto_a_su_dato_y_en_palabras_de_la_persona(): void
    {
        Http::fake(['*' => Http::response($this->answer(210, [
            'datos' => ['nombres' => 'EVA', 'clabe' => '1', 'curp' => 'XXXX000000MXXXXX00', 'sexo' => 'M', 'no_impresos' => ['fecha_nacimiento']],
            'avisos' => ["datos.lugar_defuncion='X' no aparece literal en el texto leído", 'la foto es muy chica (600 px de lado largo)'],
        ], [
            'discrepancias' => [
                "fecha_defuncion: '30/02/2026' no existe en el calendario",
                "nombre (curp): las iniciales de 'EVA' no concuerdan con las de la CURP 'XXXX'",
            ],
            'sin_verificar' => [
                'fecha_nacimiento (curp): el documento no la trae impresa',
                'fechas (fecha_defuncion <= fecha_registro): fecha_defuncion no existe en el calendario; fecha_registro no se pudo leer',
                "clabe contra el banco impreso ('Banco X' no está en el catálogo de bancos)",
            ],
        ]))]);

        $response = $this->scan('acta_defuncion')->assertJsonPath('status', 'con_observaciones')->assertJsonMissingPath('data.no_impresos');
        $this->assertSame([
            'fecha_defuncion' => "'30/02/2026' no existe en el calendario.",
            'nombres' => "Las iniciales de 'EVA' no concuerdan con las de la CURP 'XXXX'.",
            'lugar_defuncion' => 'Este dato no se ve tal cual en el documento. Compruébalo.',
            'documento' => 'La foto es muy chica (600 px de lado largo).',
            'fecha_nacimiento' => 'El documento no trae impreso este dato.',
            'fecha_registro' => 'No se pudo leer en la foto.',
            'clabe' => "No se pudo comprobar contra el banco impreso: 'Banco X' no está en el catálogo de bancos.",
        ], $this->messages($response));

        // El resumen del panel va sin cifrar: no puede llevar datos del documento.
        $this->assertStringNotContainsString('EVA', DocumentScan::sole()->message);
    }

    public function test_una_m_sin_curp_no_se_interpreta(): void
    {
        Http::fake(['*' => Http::response($this->answer(212, ['datos' => ['nombres' => 'JUAN', 'sexo' => 'M']]))]);

        $this->scan('acta_nacimiento')->assertJsonPath('data.sexo', 'M (como está impreso)');
    }

    public function test_una_licencia_permanente_lo_dice(): void
    {
        Http::fake(['*' => Http::response($this->answer(200, ['datos' => ['nombre_completo' => 'EVA']], [
            'coincidencias' => ['vigencia (permanente, sin fecha de vencimiento)'],
        ]))]);

        $this->scan('licencia_conducir')->assertJsonPath('data.vigencia', 'Permanente');
    }

    public function test_un_502_se_reintenta_una_vez(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['codigo' => 502], 502)
            ->push($this->answer(200, ['datos' => ['nombres' => 'EVA']]))]);

        $this->scan('acta_nacimiento')->assertOk()->assertJsonPath('status', 'ok');
    }

    #[DataProvider('failures')]
    public function test_una_falla_se_explica_y_no_se_guarda(int $http, int $code, int $expected): void
    {
        Http::fake(['*' => Http::response(['codigo' => $code, 'estado' => 'X', 'mensaje' => 'La llave rad_ no existe.'], $http)]);

        $this->scan('ine')->assertStatus($expected)->assertJsonStructure(['detail'])->assertDontSee('rad_');
        $this->assertDatabaseCount('document_scans', 0);
    }

    public static function failures(): array
    {
        return ['llave' => [401, 401, 502], 'error' => [500, 500, 502], 'motor' => [502, 502, 502], 'cuota' => [429, 429, 503],
            'dañado' => [200, 222, 422], 'con contraseña' => [200, 223, 422]];
    }

    public function test_si_rad_no_responde_se_avisa(): void
    {
        Http::fake(fn () => throw new ConnectionException('sin conexión'));

        $this->scan('ine')->assertStatus(503);
        $this->assertDatabaseCount('document_scans', 0);
    }

    public function test_un_tipo_inventado_no_llega_a_rad(): void
    {
        Http::fake();
        $this->scan('../admin')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_sin_llave_de_rad_vuelve_a_leer_el_ocr(): void
    {
        $this->get('/escaner')->assertInertia(fn (Assert $page) => $page->where('parallel', 3)->has('readable', 7));

        config(['services.rad.key' => '']);
        Http::fake(['ocr.test/*' => Http::response(['status' => 'rechazado', 'message' => 'x'])]);

        $this->get('/escaner')->assertInertia(fn (Assert $page) => $page->where('parallel', 1)->has('readable', 6));
        $this->scan('ine')->assertOk();
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'http://ocr.test/v1/documents/extract');
    }
}
