<?php

namespace Tests\Feature;

use App\Support\Reglas;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ValidacionesTest extends TestCase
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

    private function registro(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Ana Pérez',
            'correo' => 'ana@ejemplo.com',
            'telefono' => '+591 70011223',
            'contrasena' => 'password-segura',
            'confirmarContrasena' => 'password-segura',
        ], $cambios);
    }

    private function sesion(string $id = 'org-9'): array
    {
        return [
            'access_token' => 'token', 'refresh_token' => 'r', 'token_expires_at' => now()->addHour()->timestamp,
            'usuario' => ['id' => $id, 'email' => 'a@b.com', 'nombre' => 'Ana'],
        ];
    }

    // ---- nombre ------------------------------------------------------------

    public function test_el_nombre_debe_tener_al_menos_3_caracteres(): void
    {
        Http::fake();

        $this->from('/registro')->post('/registro', $this->registro(['nombre' => 'Al']))
            ->assertSessionHasErrors(['nombre' => 'El nombre debe tener al menos 3 caracteres.']);

        // Los espacios sobrantes no cuentan como caracteres.
        $this->from('/registro')->post('/registro', $this->registro(['nombre' => ' A ']))
            ->assertSessionHasErrors('nombre');

        Http::assertNothingSent();
    }

    public function test_un_nombre_de_3_caracteres_es_valido(): void
    {
        Http::fake(['*auth/v1/signup' => Http::response(['error_code' => 'user_already_exists'], 422)]);

        $this->post('/registro', $this->registro(['nombre' => 'Ana']))->assertSessionDoesntHaveErrors('nombre');
    }

    // ---- correo ------------------------------------------------------------

    #[DataProvider('correosInvalidos')]
    public function test_correos_con_formato_invalido_se_rechazan(string $correo): void
    {
        Http::fake();

        $this->from('/registro')->post('/registro', $this->registro(['correo' => $correo]))
            ->assertSessionHasErrors('correo');
        $this->from('/login')->post('/login', ['correo' => $correo, 'contrasena' => 'x'])
            ->assertSessionHasErrors('correo');

        Http::assertNothingSent();
    }

    public static function correosInvalidos(): array
    {
        return [
            'sin arroba' => ['anaejemplo.com'],
            'sin punto en el dominio' => ['ana@ejemplo'],
            'punto al final' => ['ana@ejemplo.'],
            'sin texto tras el punto' => ['ana@.com'],
            'sin usuario' => ['@ejemplo.com'],
            'con espacios' => ['ana perez@ejemplo.com'],
            'extension de 1 letra' => ['ana@ejemplo.c'],
        ];
    }

    #[DataProvider('correosValidos')]
    public function test_correos_con_formato_valido_se_aceptan(string $correo): void
    {
        $this->assertSame(1, preg_match(Reglas::REGEX_CORREO, $correo));
    }

    public static function correosValidos(): array
    {
        return [['ana@ejemplo.com'], ['ana.perez+eventos@mail.ejemplo.com.bo'], ['a_b-c@dominio.org']];
    }

    // ---- teléfono ----------------------------------------------------------

    #[DataProvider('telefonosInvalidos')]
    public function test_telefonos_con_caracteres_no_permitidos_se_rechazan(string $telefono): void
    {
        Http::fake();

        $this->from('/registro')->post('/registro', $this->registro(['telefono' => $telefono]))
            ->assertSessionHasErrors('telefono');

        Http::assertNothingSent();
    }

    public static function telefonosInvalidos(): array
    {
        return [
            'letras' => ['7001abcd'],
            'guiones' => ['7000-0000'],
            'parentesis' => ['(591) 70011223'],
            'mas en medio' => ['591+70011223'],
            'muy corto' => ['1234'],
            'demasiados digitos' => ['1234567890123456'],
            'solo espacios y mas' => ['+      '],
        ];
    }

    public function test_telefonos_con_numeros_espacios_y_mas_son_validos(): void
    {
        foreach (['70011223', '+591 70011223', '+591 7001 1223', '7001 1223'] as $telefono) {
            $validador = validator(['telefono' => $telefono], ['telefono' => Reglas::telefono()]);
            $this->assertTrue($validador->passes(), "Debería aceptar: {$telefono}");
        }
    }

    public function test_el_perfil_aplica_las_mismas_reglas(): void
    {
        Http::fake();

        $this->withSession($this->sesion())->from('/mi-perfil')
            ->put('/mi-perfil', ['nombre' => 'Al', 'telefono' => '70-011-223', 'contrasena' => 'x'])
            ->assertSessionHasErrors(['nombre', 'telefono']);
    }

    // ---- eventos pasados: consultas ---------------------------------------

    public function test_la_portada_solo_consulta_eventos_que_todavia_no_empezaron(): void
    {
        Http::fake([
            '*rest/v1/tipos_evento*' => Http::response([]),
            '*rest/v1/eventos*' => Http::response([]),
        ]);

        $this->get('/')->assertOk();

        Http::assertSent(function (ClientRequest $r) {
            if (!str_contains($r->url(), 'rest/v1/eventos')) {
                return false;
            }
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $consulta);

            return str_starts_with($consulta['fecha_inicio'] ?? '', 'gte.' . Reglas::ahoraEventos()->format('Y-m-d'));
        });
    }

    public function test_el_listado_excluye_pasados_con_y_sin_filtro_de_fecha(): void
    {
        Http::fake([
            '*rest/v1/tipos_evento*' => Http::response([]),
            '*rest/v1/eventos*' => Http::response([], 200, ['Content-Range' => '*/0']),
        ]);

        $hoy = Reglas::ahoraEventos()->format('Y-m-d');

        $this->get('/eventos')->assertOk();
        $this->get('/eventos?fecha=hoy')->assertOk();

        $consultas = [];
        Http::assertSent(function (ClientRequest $r) use (&$consultas) {
            if (str_contains($r->url(), 'rest/v1/eventos')) {
                parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);
                $consultas[] = $q;
            }

            return true;
        });

        $this->assertCount(2, $consultas);
        // Sin filtro de fecha: inicio >= ahora.
        $this->assertStringStartsWith('gte.' . $hoy, $consultas[0]['fecha_inicio']);
        // Con "hoy": el límite inferior también es "ahora", no el inicio del día.
        $this->assertMatchesRegularExpression('/^\(fecha_inicio\.gte\.' . $hoy . 'T(?!00:00:00Z)\d\d:\d\d:\d\dZ,/', $consultas[1]['and']);
    }

    // ---- eventos: fecha de inicio futura al crear -------------------------

    private function evento(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Festival', 'tipo_evento_id' => '1', 'ubicacion' => 'La Paz',
            'fecha_inicio' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'fecha_fin' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'precio' => 50, 'cupo' => 100,
        ], $cambios);
    }

    public function test_no_se_puede_crear_un_evento_con_inicio_en_el_pasado(): void
    {
        Http::fake(['*rest/v1/usuarios*' => Http::response([['rol' => 'usuario', 'telefono' => '70011223']])]);

        $this->withSession($this->sesion())->from('/organizador/eventos/nuevo')
            ->post('/organizador/eventos', $this->evento([
                'fecha_inicio' => now()->subDay()->format('Y-m-d\TH:i'),
                'fecha_fin' => now()->addDay()->format('Y-m-d\TH:i'),
            ]))
            ->assertSessionHasErrors(['fecha_inicio' => 'La fecha de inicio debe ser posterior a la fecha y hora actuales.']);

        Http::assertNotSent(fn (ClientRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), 'rest/v1/eventos'));
    }

    public function test_el_inicio_no_puede_ser_el_momento_actual(): void
    {
        Http::fake(['*rest/v1/usuarios*' => Http::response([['rol' => 'usuario', 'telefono' => '70011223']])]);

        $this->withSession($this->sesion())->from('/organizador/eventos/nuevo')
            ->post('/organizador/eventos', $this->evento([
                'fecha_inicio' => Reglas::ahoraEventos()->format('Y-m-d\TH:i'),
                'fecha_fin' => Reglas::ahoraEventos()->addDay()->format('Y-m-d\TH:i'),
            ]))
            ->assertSessionHasErrors('fecha_inicio');
    }

    public function test_el_nombre_del_evento_necesita_3_caracteres(): void
    {
        Http::fake(['*rest/v1/usuarios*' => Http::response([['rol' => 'usuario', 'telefono' => '70011223']])]);

        $this->withSession($this->sesion())->from('/organizador/eventos/nuevo')
            ->post('/organizador/eventos', $this->evento(['nombre' => 'ab']))
            ->assertSessionHasErrors(['nombre' => 'El nombre del evento debe tener al menos 3 caracteres.']);
    }

    public function test_un_evento_con_inicio_futuro_se_crea(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'usuario', 'telefono' => '70011223']]),
            '*rest/v1/eventos' => Http::response([['id' => 'e1']], 201),
        ]);

        $this->withSession($this->sesion())->post('/organizador/eventos', $this->evento())
            ->assertSessionHasNoErrors()->assertRedirect('/organizador/eventos');
    }

    public function test_editar_un_evento_ya_empezado_sin_cambiar_su_inicio_esta_permitido(): void
    {
        $inicio = now()->subDays(2)->startOfMinute();
        $evento = [
            'id' => 'e1', 'organizador_id' => 'org-9', 'nombre' => 'Festival', 'entradas_vendidas' => 0,
            'fecha_inicio' => $inicio->toIso8601String(), 'fotos_evento' => [],
        ];

        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'usuario']]),
            '*rest/v1/eventos*' => Http::response([$evento]),
        ]);

        $datos = $this->evento([
            'fecha_inicio' => $inicio->format('Y-m-d\TH:i'),
            'fecha_fin' => now()->addDay()->format('Y-m-d\TH:i'),
        ]);

        $this->withSession($this->sesion())->put('/organizador/eventos/e1', $datos)
            ->assertSessionDoesntHaveErrors('fecha_inicio');

        // Pero no se puede mover el inicio a otra fecha pasada.
        $this->withSession($this->sesion())->put('/organizador/eventos/e1', array_merge($datos, ['fecha_inicio' => now()->subDay()->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('fecha_inicio');
    }
}
