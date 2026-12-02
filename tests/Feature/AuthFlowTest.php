<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.supabase.url' => 'https://eventify-test.supabase.co',
            'services.supabase.key' => 'test-publishable-key',
        ]);
    }

    public function test_login_stores_supabase_tokens_and_only_basic_user_details(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'cliente']]),
            '*auth/v1/token*' => Http::response([
                'access_token' => 'access-token',
                'refresh_token' => 'refresh-token',
                'expires_in' => 3600,
                'user' => [
                    'id' => 'user-123',
                    'email' => 'cliente@example.com',
                    'user_metadata' => [
                        'nombre' => 'Cliente',
                        'rol' => 'administrador',
                    ],
                ],
            ]),
        ]);

        $response = $this->post('/login', [
            'correo' => 'cliente@example.com',
            'contrasena' => 'password-segura',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedSession();
        $this->assertSame('Cliente', session('usuario.nombre'));
        $this->assertArrayNotHasKey('rol', session('usuario'));

        Http::assertSent(fn (ClientRequest $request) =>
            str_contains($request->url(), '/auth/v1/token')
            && $request->hasHeader('apikey', 'test-publishable-key')
            && $request['email'] === 'cliente@example.com'
        );
    }

    public function test_login_failure_does_not_create_an_authenticated_session(): void
    {
        Http::fake([
            '*auth/v1/token*' => Http::response(['msg' => 'Invalid login credentials'], 400),
        ]);

        $response = $this->from('/login')->post('/login', [
            'correo' => 'cliente@example.com',
            'contrasena' => 'incorrecta',
        ]);

        $response->assertRedirect('/login')->assertSessionHasErrors('login');
        $this->assertFalse(session()->has('access_token'));
        $this->assertFalse(session()->has('usuario'));
    }

    public function test_login_con_cuenta_no_habilitada_no_menciona_correo_de_confirmacion(): void
    {
        Http::fake([
            '*auth/v1/token*' => Http::response(['error_code' => 'email_not_confirmed', 'msg' => 'Email not confirmed'], 400),
        ]);

        $this->from('/login')->post('/login', [
            'correo' => 'cliente@example.com',
            'contrasena' => 'password-segura',
        ])->assertSessionHasErrors(['login' => 'Esta cuenta todavía no está habilitada para iniciar sesión. Contacta al administrador.']);
    }

    public function test_registro_sin_confirmacion_inicia_sesion_automaticamente(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'cliente']]),
            '*auth/v1/signup' => Http::response([
                'access_token' => 'access-token',
                'refresh_token' => 'refresh-token',
                'expires_in' => 3600,
                'user' => ['id' => 'user-123', 'email' => 'cliente@example.com', 'user_metadata' => ['nombre' => 'Cliente']],
            ]),
        ]);

        $this->post('/registro', [
            'nombre' => 'Cliente',
            'correo' => 'cliente@example.com',
            'telefono' => '70011223',
            'contrasena' => 'password-segura',
            'confirmarContrasena' => 'password-segura',
        ])->assertRedirect('/')->assertSessionHas('mensaje');

        $this->assertAuthenticatedSession();
        $this->assertSame('usuario', session('rol_interfaz'));
        Http::assertSent(fn (ClientRequest $request) =>
            str_contains($request->url(), '/auth/v1/signup')
            && $request['email'] === 'cliente@example.com'
            && $request['data']['telefono'] === '70011223'
        );
        Http::assertSent(fn (ClientRequest $request) =>
            $request->method() === 'PATCH'
            && str_contains($request->url(), 'rest/v1/usuarios')
            && $request['telefono'] === '70011223'
            && $request->hasHeader('Authorization', 'Bearer access-token')
        );
    }

    public function test_registro_exige_un_telefono_valido(): void
    {
        Http::fake();

        $base = [
            'nombre' => 'Cliente',
            'correo' => 'cliente@example.com',
            'contrasena' => 'password-segura',
            'confirmarContrasena' => 'password-segura',
        ];

        $this->from('/registro')->post('/registro', $base)->assertSessionHasErrors('telefono');
        $this->from('/registro')->post('/registro', $base + ['telefono' => 'abc'])->assertSessionHasErrors('telefono');

        Http::assertNothingSent();
    }

    public function test_registro_sin_sesion_en_la_respuesta_intenta_iniciar_sesion(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'cliente']]),
            '*auth/v1/signup' => Http::response(['id' => 'user-123', 'email' => 'cliente@example.com']),
            '*auth/v1/token*' => Http::response([
                'access_token' => 'access-token',
                'refresh_token' => 'refresh-token',
                'expires_in' => 3600,
                'user' => ['id' => 'user-123', 'email' => 'cliente@example.com'],
            ]),
        ]);

        $this->post('/registro', [
            'nombre' => 'Cliente',
            'correo' => 'cliente@example.com',
            'telefono' => '70011223',
            'contrasena' => 'password-segura',
            'confirmarContrasena' => 'password-segura',
        ])->assertRedirect('/');

        $this->assertAuthenticatedSession();
    }

    public function test_registro_con_correo_existente_muestra_mensaje_claro(): void
    {
        Http::fake([
            '*auth/v1/signup' => Http::response(['error_code' => 'user_already_exists', 'msg' => 'User already registered'], 422),
        ]);

        $this->from('/registro')->post('/registro', [
            'nombre' => 'Cliente',
            'correo' => 'cliente@example.com',
            'telefono' => '70011223',
            'contrasena' => 'password-segura',
            'confirmarContrasena' => 'password-segura',
        ])->assertSessionHasErrors(['registro' => 'Ya existe una cuenta con ese correo electrónico.']);

        $this->assertFalse(session()->has('access_token'));
    }

    public function test_logout_refreshes_an_expiring_token_then_clears_the_local_session(): void
    {
        Http::fake([
            '*grant_type=refresh_token*' => Http::response([
                'access_token' => 'renewed-access-token',
                'refresh_token' => 'renewed-refresh-token',
                'expires_in' => 3600,
            ]),
            '*auth/v1/logout' => Http::response([], 204),
        ]);

        $response = $this
            ->withSession([
                'access_token' => 'old-access-token',
                'refresh_token' => 'old-refresh-token',
                'token_expires_at' => now()->subMinute()->timestamp,
                'usuario' => ['id' => 'user-123', 'email' => 'cliente@example.com', 'nombre' => 'Cliente'],
            ])
            ->post('/logout');

        $response->assertRedirect('/login')->assertSessionHas('mensaje');
        $this->assertFalse(session()->has('access_token'));
        $this->assertFalse(session()->has('refresh_token'));

        Http::assertSent(fn (ClientRequest $request) =>
            str_contains($request->url(), 'grant_type=refresh_token')
            && $request['refresh_token'] === 'old-refresh-token'
        );
        Http::assertSent(fn (ClientRequest $request) =>
            str_contains($request->url(), '/auth/v1/logout')
            && $request->hasHeader('Authorization', 'Bearer renewed-access-token')
        );
    }

    private function assertAuthenticatedSession(): void
    {
        $this->assertSame('access-token', session('access_token'));
        $this->assertSame('refresh-token', session('refresh_token'));
        $this->assertSame('user-123', session('usuario.id'));
        $this->assertIsInt(session('token_expires_at'));
    }
}
