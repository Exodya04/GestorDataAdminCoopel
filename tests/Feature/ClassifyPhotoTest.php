<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClassifyPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.clasificador.url' => 'http://clasificador.test/', 'services.clasificador.key' => 'llave-de-prueba']);
        $this->actingAs(User::factory()->create());
    }

    private function classify(?UploadedFile $file = null): TestResponse
    {
        return $this->post('/escaner/clasificar', ['file' => $file ?? UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json']);
    }

    public function test_la_foto_se_reenvia_con_la_llave_y_no_se_guarda_nada(): void
    {
        $document = [
            'tipo' => 'acta_nacimiento', 'nombre' => 'Acta de nacimiento', 'leyenda' => 'Acta de Nacimiento',
            'se_lee' => true, 'confirmar' => false, 'caja' => ['ymin' => 60, 'xmin' => 45, 'ymax' => 710, 'xmax' => 420],
        ];
        Http::fake(['clasificador.test/clasifica' => Http::response(['documentos' => [$document]])]);

        $this->classify()->assertOk()->assertExactJson(['documentos' => [$document]]);

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'http://clasificador.test/clasifica'
            && $request->hasHeader('X-API-Key', 'llave-de-prueba')
            && $request->hasFile('foto'));
        $this->assertDatabaseCount('document_scans', 0);
    }

    public function test_sin_llave_el_escaner_no_clasifica(): void
    {
        config(['services.clasificador.key' => '']);
        Http::fake();

        $this->get('/escaner')->assertInertia(fn (Assert $page) => $page->where('classifies', false));
        $this->classify()->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_con_llave_el_escaner_clasifica_y_no_muestra_la_llave(): void
    {
        $this->get('/escaner')
            ->assertInertia(fn (Assert $page) => $page->where('classifies', true))
            ->assertDontSee('llave-de-prueba');
    }

    public function test_un_pdf_no_llega_al_clasificador(): void
    {
        Http::fake();

        $this->classify(UploadedFile::fake()->create('acta.pdf', 20, 'application/pdf'))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_el_motivo_solo_se_muestra_si_habla_de_la_foto(): void
    {
        Http::fakeSequence()
            ->push(['detail' => 'No se pudo abrir la foto.'], 400)
            ->push(['detail' => 'Falta la llave de acceso.'], 401)
            ->push(['detail' => 'Falló Google.'], 502);

        $this->classify()->assertStatus(400)->assertJsonPath('detail', 'No se pudo abrir la foto.');
        $this->classify()->assertStatus(502)->assertDontSee('llave');
        $this->classify()->assertStatus(502)->assertDontSee('Google');
    }

    public function test_si_el_clasificador_no_responde_se_avisa(): void
    {
        Http::fake(fn () => throw new ConnectionException('sin conexión'));

        $this->classify()->assertStatus(503)->assertJsonStructure(['detail']);
    }
}
