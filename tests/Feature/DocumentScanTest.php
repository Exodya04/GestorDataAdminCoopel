<?php

namespace Tests\Feature;

use App\Models\DocumentScan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocumentScanTest extends TestCase
{
    use RefreshDatabase;

    /** Respuesta de la API de OCR con datos ficticios. */
    private function apiResult(array $overrides = []): array
    {
        return array_merge([
            'status' => 'con_observaciones',
            'backend' => 'ocr',
            'blur' => ['is_blurry' => false, 'laplacian_variance' => 250.0, 'threshold' => 100.0, 'reason' => 'ok'],
            'quality' => ['ok' => true, 'glare_ratio' => 0.0, 'short_side_px' => 1200, 'reasons' => [], 'document_cropped' => true],
            'classification' => ['document_type' => 'caratula_bancaria', 'side' => 'no_aplica', 'is_legible' => true, 'reason' => 'ok'],
            'data' => ['titular' => 'PERSONA FICTICIA', 'clabe' => '000000000000000000'],
            'issues' => [['field' => 'banco', 'code' => 'banco_desconocido', 'message' => 'Banco no identificado.', 'severity' => 'warning']],
            'message' => 'Documento leído con observaciones.',
            'documents' => [],
        ], $overrides);
    }

    public function test_el_escaner_se_abre_sin_iniciar_sesion(): void
    {
        $this->get('/escaner')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Escaner'));
    }

    public function test_un_escaneo_se_reenvia_a_la_api_y_se_guarda(): void
    {
        config(['services.ocr.url' => 'http://ocr.test']);
        Http::fake(['ocr.test/v1/documents/extract' => Http::response($this->apiResult())]);

        $this->post('/escaner/extraer', ['file' => UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('status', 'con_observaciones')
            ->assertJsonPath('data.titular', 'PERSONA FICTICIA');

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'http://ocr.test/v1/documents/extract'
            && $request->isMultipart());

        $scan = DocumentScan::sole();
        $this->assertSame('con_observaciones', $scan->status);
        $this->assertSame('caratula_bancaria', $scan->document_type);
        $this->assertSame(1, $scan->issues_count);
        $this->assertSame('PERSONA FICTICIA', $scan->result['data']['titular']);

        // El JSON va cifrado en la base: el titular no aparece en claro.
        $raw = DB::table('document_scans')->value('result');
        $this->assertStringNotContainsString('PERSONA FICTICIA', $raw);
    }

    public function test_varias_credenciales_se_guardan_como_un_escaneo(): void
    {
        $doc = $this->apiResult(['status' => 'ok', 'issues' => [['field' => 'x', 'code' => 'y', 'message' => 'z', 'severity' => 'warning']]]);
        Http::fake(['*' => Http::response($this->apiResult([
            'status' => 'ok', 'classification' => null, 'data' => null, 'issues' => [], 'documents' => [$doc, $doc],
        ]))]);

        $this->post('/escaner/extraer', ['file' => UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json'])
            ->assertOk();

        $scan = DocumentScan::sole();
        $this->assertSame(DocumentScan::MULTIPLE, $scan->document_type);
        $this->assertSame(2, $scan->documents_count);
        $this->assertSame(2, $scan->issues_count);
    }

    public function test_se_rechaza_un_archivo_que_no_es_foto_ni_pdf(): void
    {
        Http::fake();

        $this->post('/escaner/extraer', ['file' => UploadedFile::fake()->create('notas.txt', 2, 'text/plain')], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        Http::assertNothingSent();
        $this->assertDatabaseCount('document_scans', 0);
    }

    public function test_si_la_api_no_responde_no_se_guarda_nada(): void
    {
        Http::fake(fn () => throw new ConnectionException('sin conexión'));

        $this->post('/escaner/extraer', ['file' => UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(503)
            ->assertJsonStructure(['detail']);

        $this->assertDatabaseCount('document_scans', 0);
    }

    public function test_los_errores_de_la_api_llegan_con_su_mensaje(): void
    {
        Http::fake(['*' => Http::response(['detail' => 'No se pudo leer la imagen.'], 400)]);

        $this->post('/escaner/extraer', ['file' => UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(400)
            ->assertJsonPath('detail', 'No se pudo leer la imagen.');

        $this->assertDatabaseCount('document_scans', 0);
    }

    public function test_el_panel_y_el_detalle_piden_sesion(): void
    {
        $scan = DocumentScan::fromApiResult($this->apiResult());
        $scan->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->get("/escaneos/{$scan->id}")->assertRedirect('/login');
    }

    public function test_el_panel_lista_los_escaneos_sin_el_json(): void
    {
        DocumentScan::fromApiResult($this->apiResult())->save();
        DocumentScan::fromApiResult($this->apiResult(['status' => 'rechazado', 'classification' => null]))->save();

        $this->actingAs(User::factory()->create())
            ->get('/dashboard?status=rechazado')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('scans.data', 1)
                ->where('scans.data.0.status', 'rechazado')
                ->missing('scans.data.0.result')
                ->where('totals.con_observaciones', 1)
                ->where('totals.rechazado', 1));
    }

    public function test_el_detalle_muestra_el_json_completo(): void
    {
        $scan = DocumentScan::fromApiResult($this->apiResult());
        $scan->save();

        $this->actingAs(User::factory()->create())
            ->get("/escaneos/{$scan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Escaneos/Show')
                ->where('scan.result.data.titular', 'PERSONA FICTICIA'));
    }

    public function test_el_registro_publico_esta_apagado(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
