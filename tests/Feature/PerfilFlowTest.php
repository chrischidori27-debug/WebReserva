<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerfilFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'services.supabase.url' => 'https://eventify-test.supabase.co',
            'services.supabase.key' => 'test-publishable-key',
        ]);
    }

    private function sesion(): array
    {
        return [
            'access_token' => 'token-usuario',
            'refresh_token' => 'refresh',
            'token_expires_at' => now()->addHour()->timestamp,
            'usuario' => ['id' => 'user-1', 'email' => 'ana@example.com', 'nombre' => 'Ana'],
        ];
    }

    private function datos(array $extra = []): array
    {
        return $extra + ['nombre' => 'Ana Maria', 'telefono' => '70011223', 'contrasena' => 'password-segura'];
    }

    public function test_el_perfil_requiere_sesion(): void
    {
        Http::fake();

        $this->get('/mi-perfil')->assertRedirect('/login');
        $this->put('/mi-perfil', $this->datos())->assertRedirect('/login');
        Http::assertNothingSent();
    }

    public function test_muestra_los_datos_actuales_y_pide_la_contrasena(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['id' => 'user-1', 'nombre' => 'Ana', 'email' => 'ana@example.com', 'telefono' => '70099887', 'rol' => 'usuario']]),
        ]);

        $this->withSession($this->sesion())->get('/mi-perfil')
            ->assertOk()->assertSee('70099887')->assertSee('ana@example.com')->assertSee('Contraseña actual');
    }

    public function test_con_la_contrasena_correcta_actualiza_solo_nombre_y_telefono(): void
    {
        Http::fake([
            '*auth/v1/token*' => Http::response(['access_token' => 'token-de-verificacion', 'refresh_token' => 'r', 'user' => ['id' => 'user-1']]),
            '*auth/v1/logout*' => Http::response([], 204),
            '*rest/v1/usuarios*' => Http::response([['id' => 'user-1', 'nombre' => 'Ana Maria', 'telefono' => '70011223']]),
        ]);

        $this->withSession($this->sesion())
            ->put('/mi-perfil', $this->datos(['rol' => 'administrador', 'email' => 'otro@example.com', 'id' => 'otro-usuario']))
            ->assertRedirect('/mi-perfil')->assertSessionHas('mensaje');

        $this->assertSame('Ana Maria', session('usuario.nombre'));

        // La contraseña se verifica con el correo de la sesión, no con uno enviado por el formulario.
        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), 'grant_type=password')
            && $r['email'] === 'ana@example.com' && $r['password'] === 'password-segura');
        // La sesión creada para verificar se cierra solo localmente (no cierra la sesión actual).
        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), '/auth/v1/logout?scope=local')
            && $r->hasHeader('Authorization', 'Bearer token-de-verificacion'));
        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'PATCH'
            && str_contains(urldecode($r->url()), 'id=eq.user-1')
            && $r->hasHeader('Authorization', 'Bearer token-usuario')
            && $r->data() === ['nombre' => 'Ana Maria', 'telefono' => '70011223']);
    }

    public function test_con_contrasena_incorrecta_no_se_modifica_nada(): void
    {
        Http::fake([
            '*auth/v1/token*' => Http::response(['error_code' => 'invalid_credentials', 'msg' => 'Invalid login credentials'], 400),
        ]);

        $this->withSession($this->sesion())->from('/mi-perfil')
            ->put('/mi-perfil', $this->datos(['contrasena' => 'incorrecta']))
            ->assertRedirect('/mi-perfil')->assertSessionHasErrors(['contrasena' => 'La contraseña es incorrecta.']);

        $this->assertSame('Ana', session('usuario.nombre'));
        Http::assertNotSent(fn (ClientRequest $r) => $r->method() === 'PATCH');
    }

    public function test_si_supabase_no_puede_verificar_la_contrasena_no_se_modifica_nada(): void
    {
        Http::fake(['*auth/v1/token*' => Http::response(['msg' => 'rate limit'], 429)]);

        $this->withSession($this->sesion())->from('/mi-perfil')
            ->put('/mi-perfil', $this->datos())
            ->assertSessionHasErrors('perfil');

        Http::assertNotSent(fn (ClientRequest $r) => $r->method() === 'PATCH');
    }

    public function test_valida_los_campos_en_backend(): void
    {
        Http::fake();

        $this->withSession($this->sesion())->from('/mi-perfil')
            ->put('/mi-perfil', ['nombre' => '', 'telefono' => 'abc'])
            ->assertSessionHasErrors(['nombre', 'telefono', 'contrasena']);

        Http::assertNothingSent();
    }
}
