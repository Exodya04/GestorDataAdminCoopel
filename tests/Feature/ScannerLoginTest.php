<?php

namespace Tests\Feature;

use App\Models\DocumentScan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Para escanear se inicia sesión y cada escaneo guarda quién lo hizo; el panel es solo para administradores. */
class ScannerLoginTest extends TestCase
{
    use RefreshDatabase;

    private function send(string $url): TestResponse
    {
        return $this->post($url, ['file' => UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json']);
    }

    private function savedScan(?User $user = null): DocumentScan
    {
        $scan = DocumentScan::fromApiResult(['status' => 'ok', 'message' => 'Documento leído.'])->user()->associate($user);
        $scan->save();

        return $scan;
    }

    public function test_sin_sesion_no_se_escanea_ni_se_consulta(): void
    {
        Http::fake();
        $scan = $this->savedScan();

        foreach (['/escaner', '/dashboard', "/escaneos/{$scan->id}"] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->send('/escaner/clasificar')->assertUnauthorized();
        $this->send('/escaner/extraer')->assertUnauthorized();

        Http::assertNothingSent();
        $this->assertDatabaseCount('document_scans', 1);
    }

    public function test_despues_de_entrar_se_vuelve_al_escaner(): void
    {
        $user = User::factory()->create();

        $this->get('/escaner')->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on'])
            ->assertRedirect('/escaner')
            ->assertCookie(auth()->guard('web')->getRecallerName());
        $this->get('/escaner')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Escaner')
            ->where('auth.user.name', $user->name)
            ->where('auth.user.is_admin', false));
    }

    public function test_cada_escaneo_guarda_quien_lo_hizo(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ok', 'message' => 'Documento leído.'])]);
        [$eva, $luis] = User::factory(2)->create();

        $this->actingAs($eva)->send('/escaner/extraer')->assertOk();
        $this->actingAs($luis)->send('/escaner/extraer')->assertOk();

        $this->assertSame([$eva->id, $luis->id], DocumentScan::orderBy('id')->pluck('user_id')->all());
    }

    public function test_una_cuenta_solo_para_escanear_no_ve_el_panel(): void
    {
        $user = User::factory()->create();
        $scan = $this->savedScan($user);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/escaner');
        $this->get("/escaneos/{$scan->id}")->assertRedirect('/escaner');
    }

    public function test_el_panel_dice_quien_escaneo_y_filtra_por_usuario(): void
    {
        $eva = User::factory()->create(['name' => 'Eva Ficticia', 'email' => 'eva@example.com']);
        $scan = $this->savedScan($eva);
        $this->savedScan();
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('scans.data', 2)
            ->where('scans.data.0.user', null)
            ->where('scans.data.1.user', ['name' => 'Eva Ficticia', 'email' => 'eva@example.com'])
            ->where('users', [['id' => $eva->id, 'name' => 'Eva Ficticia', 'email' => 'eva@example.com']]));
        $this->get("/dashboard?user={$eva->id}")->assertInertia(fn (Assert $page) => $page
            ->has('scans.data', 1)
            ->where('scans.data.0.id', $scan->id)
            ->where('filters.user', (string) $eva->id));
        $this->get('/dashboard?user=sin_usuario')->assertInertia(fn (Assert $page) => $page
            ->has('scans.data', 1)
            ->where('scans.data.0.user', null));
        $this->get('/dashboard?user=otra-cosa')->assertSessionHasErrors('user');

        $this->get("/escaneos/{$scan->id}")->assertInertia(fn (Assert $page) => $page->where('scan.user.name', 'Eva Ficticia'));
    }

    public function test_el_limite_de_escaneos_es_por_usuario(): void
    {
        config(['services.clasificador.url' => 'http://clasificador.test', 'services.clasificador.key' => 'x']);
        Http::fake(['*' => Http::response(['documentos' => []])]);
        [$eva, $luis] = User::factory(2)->create();

        $this->actingAs($eva);
        foreach (range(1, 10) as $_) {
            $this->send('/escaner/clasificar')->assertOk();
        }
        $this->send('/escaner/clasificar')->assertTooManyRequests();
        $this->actingAs($luis)->send('/escaner/clasificar')->assertOk();
    }

    public function test_el_comando_crea_cuentas_para_escanear_o_para_el_panel(): void
    {
        $this->artisan('usuarios:crear', ['--name' => 'Eva', '--email' => 'eva@example.com'])
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-de-prueba')
            ->expectsQuestion('Confirma la contraseña', 'clave-de-prueba')
            ->expectsConfirmation('¿Puede ver en el panel los escaneos de todos?', 'no')
            ->assertSuccessful();
        $this->artisan('usuarios:crear', ['--name' => 'Luis', '--email' => 'luis@example.com', '--panel' => true])
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-de-prueba')
            ->expectsQuestion('Confirma la contraseña', 'clave-de-prueba')
            ->assertSuccessful();

        $this->assertSame(['Eva' => false, 'Luis' => true], User::orderBy('id')->pluck('is_admin', 'name')->all());
    }

    public function test_el_comando_cambia_la_contrasena_de_una_cuenta_que_ya_existe(): void
    {
        $user = User::factory()->admin()->create(['email' => 'eva@example.com']);
        $question = 'eva@example.com ya tiene cuenta. ¿Cambiarle la contraseña?';

        $this->artisan('usuarios:crear', ['--name' => 'Eva', '--email' => 'eva@example.com'])
            ->expectsConfirmation($question, 'no')
            ->assertFailed();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->artisan('usuarios:crear', ['--name' => 'Eva', '--email' => 'eva@example.com'])
            ->expectsConfirmation($question, 'yes')
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-nueva')
            ->expectsQuestion('Confirma la contraseña', 'clave-nueva')
            ->expectsConfirmation('¿Puede ver en el panel los escaneos de todos?', 'yes')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('clave-nueva', User::sole()->password));
        $this->assertTrue(User::sole()->is_admin);
    }

    public function test_el_login_avisa_en_espanol(): void
    {
        $this->post('/login', ['email' => 'nadie@example.com', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);
    }
}
