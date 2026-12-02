<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EventifyFlowTest extends TestCase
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

    private function sesion(string $id = 'user-1'): array
    {
        return [
            'access_token' => 'token-usuario',
            'refresh_token' => 'refresh',
            'token_expires_at' => now()->addHour()->timestamp,
            'usuario' => ['id' => $id, 'email' => 'a@b.com', 'nombre' => 'Ana'],
        ];
    }

    public function test_inicio_aplica_busqueda_y_categoria_en_la_consulta(): void
    {
        Http::fake([
            '*rest/v1/tipos_evento*' => Http::response([['id' => '1', 'nombre' => 'Conciertos']]),
            '*rest/v1/eventos*' => Http::response([]),
        ]);

        $this->get('/?q=rock&tipo=1')->assertOk()->assertSee('No encontramos eventos');

        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), 'rest/v1/eventos')
            && str_contains(urldecode($r->url()), 'nombre=ilike.*rock*')
            && str_contains($r->url(), 'tipo_evento_id=eq.1'));
    }

    public function test_reservar_requiere_autenticacion(): void
    {
        Http::fake();

        $this->post('/eventos/abc/reservar', ['cantidad' => 2])->assertRedirect('/login');
        Http::assertNothingSent();
    }

    public function test_reservar_usa_la_funcion_sql_y_ignora_precios_enviados(): void
    {
        Http::fake([
            '*rest/v1/rpc/reservar_entradas' => Http::response(['id' => 'r1']),
            '*rest/v1/eventos*' => Http::response([['id' => 'abc', 'organizador_id' => 'otro-organizador']]),
        ]);

        $this->withSession($this->sesion())
            ->post('/eventos/abc/reservar', ['cantidad' => 2, 'precio_unitario' => 0, 'monto_total' => 0])
            ->assertRedirect('/reservas/r1');

        Http::assertSentCount(2);
        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), '/rpc/reservar_entradas')
            && $r->hasHeader('Authorization', 'Bearer token-usuario')
            && $r->data() === ['p_evento_id' => 'abc', 'p_cantidad' => 2]);
    }

    public function test_reservar_valida_la_cantidad_en_backend(): void
    {
        Http::fake();

        $this->withSession($this->sesion())
            ->from('/eventos/abc')
            ->post('/eventos/abc/reservar', ['cantidad' => 0])
            ->assertSessionHasErrors('cantidad');

        Http::assertNothingSent();
    }

    public function test_error_de_la_funcion_sql_se_muestra_al_usuario(): void
    {
        Http::fake([
            '*rpc/reservar_entradas' => Http::response(['message' => 'No hay cupo suficiente'], 400),
            '*rest/v1/eventos*' => Http::response([['id' => 'abc', 'organizador_id' => 'otro-organizador']]),
        ]);

        $this->withSession($this->sesion())
            ->from('/eventos/abc')
            ->post('/eventos/abc/reservar', ['cantidad' => 3])
            ->assertSessionHasErrors('compra');
    }

    public function test_no_se_puede_reservar_en_un_evento_propio(): void
    {
        Http::fake([
            '*rest/v1/eventos*' => Http::response([['id' => 'abc', 'organizador_id' => 'user-1']]),
            '*rest/v1/rpc/reservar_entradas' => Http::response(['id' => 'r1']),
        ]);

        $this->withSession($this->sesion('user-1'))
            ->from('/eventos/abc')
            ->post('/eventos/abc/reservar', ['cantidad' => 1])
            ->assertSessionHasErrors(['compra' => 'No puedes reservar entradas en tu propio evento.']);

        Http::assertNotSent(fn (ClientRequest $r) => str_contains($r->url(), '/rpc/reservar_entradas'));
    }

    public function test_un_usuario_puede_crear_eventos_pero_no_entra_a_administracion(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['id' => 'user-1', 'rol' => 'cliente']]),
            '*rest/v1/tipos_evento*' => Http::response([['id' => '1', 'nombre' => 'Festivales']]),
        ]);

        $this->withSession($this->sesion())->get('/organizador/eventos/nuevo')->assertOk()->assertSee('Crear evento');
        $this->withSession($this->sesion())->get('/admin')->assertForbidden();
    }

    public function test_organizador_no_accede_a_administracion(): void
    {
        Http::fake(['*rest/v1/usuarios*' => Http::response([['id' => 'user-1', 'rol' => 'organizador']])]);

        $this->withSession($this->sesion())->get('/admin')->assertForbidden();
    }

    public function test_el_rol_se_verifica_en_servidor_aunque_la_sesion_diga_administrador(): void
    {
        Http::fake(['*rest/v1/usuarios*' => Http::response([['rol' => 'cliente']])]);

        $this->withSession($this->sesion() + ['rol_interfaz' => 'administrador'])
            ->get('/admin')->assertForbidden();
    }

    public function test_crear_evento_toma_el_organizador_de_la_sesion(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'usuario', 'telefono' => '70011223']]),
            '*rest/v1/eventos' => Http::response([['id' => 'e1']], 201),
        ]);

        $this->withSession($this->sesion('org-9'))->post('/organizador/eventos', [
            'organizador_id' => 'otro-usuario',
            'entradas_vendidas' => 999,
            'accion' => 'publicar',
            'nombre' => 'Festival',
            'tipo_evento_id' => '1',
            'ubicacion' => 'La Paz',
            'fecha_inicio' => now()->addDay()->format('Y-m-d\TH:i'),
            'fecha_fin' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'precio' => 50,
            'cupo' => 100,
        ])->assertRedirect('/organizador/eventos');

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), 'rest/v1/eventos')
            && $r['organizador_id'] === 'org-9'
            && !isset($r['entradas_vendidas'])
            && $r['estado'] === 'publicado');
    }

    public function test_el_organizador_no_puede_crear_eventos_finalizados(): void
    {
        Http::fake(['*rest/v1/usuarios*' => Http::response([['rol' => 'usuario', 'telefono' => '70011223']])]);

        $this->withSession($this->sesion('org-9'))->from('/organizador/eventos/nuevo')->post('/organizador/eventos', [
            'estado' => 'finalizado', 'nombre' => 'Festival', 'tipo_evento_id' => '1', 'ubicacion' => 'La Paz',
            'fecha_inicio' => now()->addDay()->format('Y-m-d\TH:i'),
            'fecha_fin' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'precio' => 50, 'cupo' => 100,
        ])->assertSessionHasErrors('estado');

        Http::assertNotSent(fn (ClientRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), 'rest/v1/eventos'));
    }

    public function test_sin_telefono_en_el_perfil_se_pide_y_se_guarda_al_crear_el_evento(): void
    {
        Http::fake([
            // 1) perfil en la petición sin teléfono, 2) perfil en la petición válida, 3) PATCH del teléfono
            '*rest/v1/usuarios*' => Http::sequence()
                ->push([['rol' => 'usuario', 'telefono' => null]])
                ->push([['rol' => 'usuario', 'telefono' => null]])
                ->push([['id' => 'org-9', 'telefono' => '70011223']]),
            '*rest/v1/eventos' => Http::response([['id' => 'e1']], 201),
        ]);

        $evento = [
            'nombre' => 'Festival', 'tipo_evento_id' => '1', 'ubicacion' => 'La Paz',
            'fecha_inicio' => now()->addDay()->format('Y-m-d\TH:i'),
            'fecha_fin' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'precio' => 50, 'cupo' => 100,
        ];

        $this->withSession($this->sesion('org-9'))->from('/organizador/eventos/nuevo')
            ->post('/organizador/eventos', $evento)->assertSessionHasErrors('telefono');

        $this->withSession($this->sesion('org-9'))
            ->post('/organizador/eventos', $evento + ['telefono' => '70011223'])
            ->assertRedirect('/organizador/eventos');

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'PATCH'
            && str_contains($r->url(), 'rest/v1/usuarios') && $r['telefono'] === '70011223');
        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), 'rest/v1/eventos') && !isset($r['telefono']));
    }

    public function test_organizador_no_puede_editar_eventos_de_otro(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'organizador']]),
            '*rest/v1/eventos*' => Http::response([['id' => 'e1', 'organizador_id' => 'otro', 'entradas_vendidas' => 0]]),
        ]);

        $this->withSession($this->sesion('org-9'))->get('/organizador/eventos/e1/editar')->assertNotFound();
        $this->withSession($this->sesion('org-9'))
            ->patch('/organizador/eventos/e1/estado', ['estado' => 'cancelado'])->assertNotFound();
    }

    public function test_el_dueno_ve_los_asistentes_de_su_evento_con_la_funcion_sql(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'cliente']]),
            '*rest/v1/rpc/asistentes_evento' => Http::response([[
                'reserva_id' => 'r1', 'cliente_id' => 'c1', 'nombre' => 'Lucia Mamani', 'email' => 'lucia@x.com',
                'cantidad' => 2, 'monto_total' => 100, 'estado' => 'confirmada', 'creado_en' => now()->toIso8601String(),
            ]]),
            '*rest/v1/eventos*' => Http::response([[
                'id' => 'e1', 'organizador_id' => 'org-9', 'nombre' => 'Festival Andino', 'cupo' => 10, 'entradas_vendidas' => 2,
            ]]),
        ]);

        $this->withSession($this->sesion('org-9'))->get('/organizador/eventos/e1/asistentes')
            ->assertOk()->assertSee('Lucia Mamani')->assertSee('lucia@x.com');

        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), '/rpc/asistentes_evento')
            && $r->hasHeader('Authorization', 'Bearer token-usuario')
            && $r->data() === ['p_evento_id' => 'e1']);
    }

    public function test_no_se_ven_los_asistentes_de_un_evento_ajeno(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'cliente']]),
            '*rest/v1/eventos*' => Http::response([['id' => 'e1', 'organizador_id' => 'otro', 'nombre' => 'Ajeno']]),
        ]);

        $this->withSession($this->sesion('org-9'))->get('/organizador/eventos/e1/asistentes')->assertNotFound();
        Http::assertNotSent(fn (ClientRequest $r) => str_contains($r->url(), '/rpc/asistentes_evento'));
    }

    public function test_administrador_ve_el_panel_y_no_puede_cambiar_su_propio_rol(): void
    {
        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['id' => 'admin-1', 'nombre' => 'Root', 'email' => 'r@x.com', 'rol' => 'administrador']]),
            '*rest/v1/rpc/admin_resumen' => Http::response([
                'usuarios' => 3, 'eventos_publicados' => 2, 'reservas' => 5, 'pagos_total' => 250,
                'reservas_por_dia' => [['dia' => now()->toDateString(), 'total' => 2]],
                'actividad' => [['tipo' => 'usuario', 'texto' => 'Nuevo usuario · Ana', 'fecha' => now()->toIso8601String()]],
            ]),
            '*rest/v1/eventos*' => Http::response([]),
        ]);

        $this->withSession($this->sesion('admin-1'))->get('/admin')->assertOk()
            ->assertSee('Resumen de la plataforma')->assertSee('Nuevo usuario');
        $this->withSession($this->sesion('admin-1'))
            ->patch('/admin/usuarios/admin-1/rol', ['rol' => 'usuario'])
            ->assertSessionHasErrors('admin');
    }

    public function test_vistas_con_datos_se_renderizan(): void
    {
        $evento = [
            'id' => 'e1', 'organizador_id' => 'org-9', 'nombre' => 'Festival Andino', 'descripcion' => null,
            'ubicacion' => 'La Paz', 'fecha_inicio' => now()->addDay()->toIso8601String(),
            'fecha_fin' => now()->addDays(2)->toIso8601String(), 'precio' => 50, 'cupo' => 10,
            'entradas_vendidas' => 4, 'estado' => 'publicado', 'tipo_evento_id' => '1',
            'tipos_evento' => ['nombre' => 'Festivales'], 'fotos_evento' => [],
        ];

        Http::fake([
            '*rest/v1/usuarios*' => Http::response([['rol' => 'organizador']]),
            '*rest/v1/tipos_evento*' => Http::response([['id' => '1', 'nombre' => 'Festivales']]),
            '*rest/v1/rpc/contacto_organizador' => Http::response([['nombre' => 'Marcos Rios', 'telefono' => '70099887']]),
            '*rest/v1/reservas*' => Http::response([[
                'id' => 'r1', 'cantidad' => 2, 'precio_unitario' => 50, 'monto_total' => 100, 'estado' => 'confirmada',
                'eventos' => ['nombre' => 'Festival Andino', 'ubicacion' => 'La Paz', 'fecha_inicio' => $evento['fecha_inicio']],
                'pagos' => [['estado' => 'pagado', 'referencia' => 'SIM-1']],
            ]]),
            '*rest/v1/eventos*' => Http::response([$evento]),
        ]);

        $this->get('/eventos/e1')->assertOk()->assertSee('Festival Andino')->assertSee('6 entradas disponibles')
            ->assertSee('Inicia sesión para reservar');
        $this->withSession($this->sesion())->get('/eventos/e1')->assertSee('Reservar entradas')
            ->assertSee('Marcos Rios')->assertSee('70099887');
        $this->withSession($this->sesion())->get('/mis-reservas')->assertOk()->assertSee('Festival Andino')->assertSee('Confirmada');
        $this->get('/eventos')->assertOk()->assertSee('Todos los eventos')->assertSee('Festival Andino');
        $this->withSession($this->sesion('org-9'))->get('/organizador/eventos')->assertOk()->assertSee('4 / 10');
        $this->withSession($this->sesion('org-9'))->get('/organizador/eventos/nuevo')->assertOk()->assertSee('Crear evento');
        $this->withSession($this->sesion('org-9'))->get('/organizador/eventos/e1/editar')->assertOk()->assertSee('Guardar cambios');
        $this->get('/')->assertOk()->assertSee('Ver detalles');
    }

    private function reservaDe(string $cliente, string $estado = 'pendiente'): array
    {
        return [
            'id' => 'r1', 'cliente_id' => $cliente, 'cantidad' => 2, 'precio_unitario' => 50, 'monto_total' => 100,
            'estado' => $estado,
            'eventos' => [
                'id' => 'e1', 'nombre' => 'Festival Andino', 'ubicacion' => 'La Paz', 'estado' => 'publicado',
                'fecha_inicio' => now()->addDay()->toIso8601String(), 'tipos_evento' => ['nombre' => 'Festivales'], 'fotos_evento' => [],
            ],
            'pagos' => $estado === 'confirmada' ? [['estado' => 'pagado', 'metodo' => 'tarjeta', 'referencia' => 'REF-9']] : [],
        ];
    }

    public function test_la_reserva_pendiente_muestra_el_paso_de_pago(): void
    {
        Http::fake(['*rest/v1/reservas*' => Http::response([$this->reservaDe('user-1')])]);

        $this->withSession($this->sesion('user-1'))->get('/reservas/r1')
            ->assertOk()->assertSee('Confirma tu reserva')->assertSee('Pendiente de pago')->assertSee('Confirmar y pagar Bs 100.00');
    }

    public function test_la_reserva_confirmada_muestra_el_comprobante(): void
    {
        Http::fake(['*rest/v1/reservas*' => Http::response([$this->reservaDe('user-1', 'confirmada')])]);

        $this->withSession($this->sesion('user-1'))->get('/reservas/r1')
            ->assertOk()->assertSee('Reserva confirmada')->assertSee('REF-9');
    }

    public function test_no_se_ve_la_reserva_de_otro_cliente(): void
    {
        Http::fake(['*rest/v1/reservas*' => Http::response([$this->reservaDe('otro-cliente')])]);

        $this->withSession($this->sesion('user-1'))->get('/reservas/r1')->assertNotFound();
    }

    public function test_pagar_envia_solo_metodo_y_referencia_a_la_funcion_sql(): void
    {
        Http::fake(['*rest/v1/rpc/pagar_reserva' => Http::response(['reserva_id' => 'r1', 'referencia' => 'REF-9'])]);

        $this->withSession($this->sesion('user-1'))
            ->post('/reservas/r1/pagar', ['metodo' => 'qr', 'referencia' => 'REF-9', 'monto_total' => 0])
            ->assertRedirect('/reservas/r1');

        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), '/rpc/pagar_reserva')
            && $r->hasHeader('Authorization', 'Bearer token-usuario')
            && $r->data() === ['p_reserva_id' => 'r1', 'p_metodo' => 'qr', 'p_referencia' => 'REF-9']);
    }

    public function test_pagar_rechaza_un_metodo_no_permitido(): void
    {
        Http::fake();

        $this->withSession($this->sesion('user-1'))->from('/reservas/r1')
            ->post('/reservas/r1/pagar', ['metodo' => 'bitcoin'])
            ->assertSessionHasErrors('metodo');

        Http::assertNothingSent();
    }

    public function test_cancelar_reserva_usa_la_funcion_sql(): void
    {
        Http::fake(['*rest/v1/rpc/cancelar_reserva' => Http::response(['id' => 'r1', 'estado' => 'cancelada'])]);

        $this->withSession($this->sesion('user-1'))->post('/reservas/r1/cancelar')->assertRedirect('/mis-reservas');

        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), '/rpc/cancelar_reserva')
            && $r->data() === ['p_reserva_id' => 'r1']);
    }

    public function test_el_listado_aplica_fecha_precio_y_paginacion(): void
    {
        Http::fake([
            '*rest/v1/tipos_evento*' => Http::response([['id' => '1', 'nombre' => 'Conciertos']]),
            '*rest/v1/eventos*' => Http::response([], 200, ['Content-Range' => '*/0']),
        ]);

        $this->get('/eventos?fecha=mes&precio=100&pagina=1')->assertOk()->assertSee('No encontramos eventos');

        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), 'rest/v1/eventos')
            && str_contains(urldecode($r->url()), 'precio=lte.100')
            && str_contains(urldecode($r->url()), 'and=(fecha_inicio.gte.')
            && str_contains(urldecode($r->url()), 'limit=6'));
    }

    public function test_un_usuario_no_puede_llamar_a_las_acciones_de_administracion(): void
    {
        Http::fake(['*rest/v1/usuarios*' => Http::response([['id' => 'user-1', 'rol' => 'usuario']])]);

        $this->withSession($this->sesion())->get('/admin/pagos')->assertForbidden();
        $this->withSession($this->sesion())->delete('/admin/reservas/r1')->assertForbidden();
        $this->withSession($this->sesion())->delete('/admin/usuarios/otro')->assertForbidden();
        $this->withSession($this->sesion())->patch('/admin/pagos/p1/estado', ['estado' => 'pagado'])->assertForbidden();
    }
}
