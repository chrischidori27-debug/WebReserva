<?php

namespace App\Services;

use App\Support\Reglas;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SupabaseService
{
    /** Roles de la base de datos que la aplicación trata como un único rol "usuario". */
    public const ROLES_USUARIO = ['cliente', 'organizador'];

    /** Convierte el rol guardado en public.usuarios al rol que usa la aplicación (usuario | administrador). */
    public static function rolSimplificado(?string $rol): ?string
    {
        return in_array($rol, self::ROLES_USUARIO, true) ? 'usuario' : $rol;
    }

    private ?string $url;
    private ?string $key;

    public function __construct()
    {
        $this->url = config('services.supabase.url');
        $this->key = config('services.supabase.key');
    }

    private function client(): PendingRequest
    {
        if (empty($this->url) || empty($this->key)) {
            throw new RuntimeException('La configuración de Supabase está incompleta.');
        }

        return Http::baseUrl(rtrim($this->url, '/'))
            ->acceptJson()
            ->withHeaders(['apikey' => $this->key])
            ->timeout(10);
    }

    public function consultar(string $tabla): Response
    {
        return $this->client()
            ->withToken($this->key)
            ->get('/rest/v1/' . $tabla, ['select' => '*']);
    }

    public function consultarPublicados(): Response
    {
        return $this->client()
            ->withToken($this->key)
            ->get('/rest/v1/eventos', [
            'select' => '*,tipos_evento(nombre)',
            'estado' => 'eq.publicado',
            'order' => 'fecha_inicio.asc'
        ]);
    }

    public function registrarUsuario(string $nombre, string $correo, string $contrasena, ?string $telefono = null): Response
    {
        return $this->client()->post('/auth/v1/signup', [
            'email' => $correo,
            'password' => $contrasena,
            'data' => array_filter(['nombre' => $nombre, 'telefono' => $telefono]),
        ]);
    }

    public function iniciarSesion(string $correo, string $contrasena): Response
    {
        return $this->client()->post('/auth/v1/token?grant_type=password', [
            'email' => $correo,
            'password' => $contrasena,
        ]);
    }

    public function renovarSesion(string $refreshToken): Response
    {
        return $this->client()->post('/auth/v1/token?grant_type=refresh_token', [
            'refresh_token' => $refreshToken,
        ]);
    }

    public function cerrarSesion(string $accessToken): Response
    {
        return $this->client()
            ->withToken($accessToken)
            ->post('/auth/v1/logout');
    }

    /* ---------------------------------------------------------------
     |  Operaciones con el token del usuario (respetan RLS)
     |---------------------------------------------------------------*/

    private function clienteUsuario(string $accessToken): PendingRequest
    {
        return $this->client()->withToken($accessToken);
    }

    /** Elimina caracteres con significado especial en filtros PostgREST. */
    private function limpiarBusqueda(string $texto): string
    {
        return trim(str_replace(['*', ',', '(', ')', '%', '_', '\\', ':'], ' ', $texto));
    }

    public function eventosPublicos(?string $busqueda = null, ?string $tipoId = null): Response
    {
        $consulta = [
            'select' => '*,tipos_evento(nombre),fotos_evento(url,orden)',
            'estado' => 'eq.publicado',
            // Solo eventos que todavía no empezaron.
            'fecha_inicio' => 'gte.' . Reglas::ahoraParaConsulta(),
            'order' => 'fecha_inicio.asc',
        ];

        $busqueda = $busqueda ? $this->limpiarBusqueda($busqueda) : '';
        if ($busqueda !== '') {
            $consulta['nombre'] = 'ilike.*' . $busqueda . '*';
        }
        if ($tipoId !== null && $tipoId !== '') {
            $consulta['tipo_evento_id'] = 'eq.' . $tipoId;
        }

        return $this->client()->withToken($this->key)->get('/rest/v1/eventos', $consulta);
    }

    public function evento(string $id, ?string $accessToken = null): Response
    {
        return $this->clienteUsuario($accessToken ?: $this->key)->get('/rest/v1/eventos', [
            'select' => '*,tipos_evento(nombre),fotos_evento(id,url,orden)',
            'id' => 'eq.' . $id,
            'limit' => 1,
        ]);
    }

    public function perfil(string $usuarioId, string $accessToken): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/usuarios', [
            'select' => 'id,nombre,email,telefono,rol',
            'id' => 'eq.' . $usuarioId,
            'limit' => 1,
        ]);
    }

    /** Guarda el teléfono en el perfil propio (RLS: solo la fila del usuario autenticado). */
    public function actualizarTelefono(string $accessToken, string $usuarioId, string $telefono): Response
    {
        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->patch('/rest/v1/usuarios?' . http_build_query(['id' => 'eq.' . $usuarioId, 'select' => 'id,telefono']), [
                'telefono' => $telefono,
            ]);
    }

    /** Actualiza el perfil propio (RLS). El llamador decide qué campos se envían: nunca el rol. */
    public function actualizarPerfil(string $accessToken, string $usuarioId, array $datos): Response
    {
        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->patch('/rest/v1/usuarios?' . http_build_query(['id' => 'eq.' . $usuarioId, 'select' => 'id,nombre,email,telefono']), $datos);
    }

    /**
     * Comprueba la contraseña del usuario contra Supabase Auth. La sesión que se crea para la
     * comprobación se cierra enseguida con scope=local, así que no afecta a la sesión actual.
     *
     * @throws RuntimeException si Supabase no puede responder con certeza (límite de intentos, error del servicio).
     */
    public function verificarContrasena(string $correo, string $contrasena): bool
    {
        $respuesta = $this->iniciarSesion($correo, $contrasena);

        if (in_array($respuesta->status(), [400, 401, 422], true)) {
            return false;
        }

        if (!$respuesta->successful()) {
            throw new RuntimeException('No se pudo verificar la contraseña (HTTP ' . $respuesta->status() . ').');
        }

        $token = $respuesta->json()['access_token'] ?? null;

        if ($token) {
            try {
                $this->client()->withToken($token)->post('/auth/v1/logout?scope=local');
            } catch (\Throwable) {
                // La contraseña ya es correcta; si el cierre falla solo queda una sesión sin usar.
            }
        }

        return true;
    }

    /** Nombre y teléfono del organizador de un evento publicado (función SQL contacto_organizador). */
    public function contactoOrganizador(string $accessToken, string $eventoId): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/contacto_organizador', [
            'p_evento_id' => $eventoId,
        ]);
    }

    /** Compra mediante la función transaccional comprar_entradas (no inserta en reservas/pagos). */
    public function comprarEntradas(string $accessToken, string $eventoId, int $cantidad): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/comprar_entradas', [
            config('services.supabase.rpc_param_evento', 'p_evento_id') => $eventoId,
            config('services.supabase.rpc_param_cantidad', 'p_cantidad') => $cantidad,
        ]);
    }

    /**
     * Asistentes de un evento mediante la función SQL asistentes_evento (SECURITY DEFINER).
     * La función comprueba en la base de datos que el llamador sea el organizador del evento.
     */
    public function asistentesDeEvento(string $accessToken, string $eventoId): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/asistentes_evento', [
            'p_evento_id' => $eventoId,
        ]);
    }

    public function reservasDeCliente(string $accessToken, string $clienteId): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/reservas', [
            'select' => '*,eventos(id,nombre,ubicacion,fecha_inicio,estado,tipos_evento(nombre),fotos_evento(url,orden)),pagos(metodo,estado,referencia,pagado_en)',
            'cliente_id' => 'eq.' . $clienteId,
            'order' => 'creado_en.desc',
        ]);
    }

    public function eventosDeOrganizador(string $accessToken, string $organizadorId): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/eventos', [
            'select' => '*,tipos_evento(nombre),fotos_evento(url,orden)',
            'organizador_id' => 'eq.' . $organizadorId,
            'order' => 'creado_en.desc',
        ]);
    }

    public function crearEvento(string $accessToken, array $datos): Response
    {
        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->post('/rest/v1/eventos', $datos);
    }

    /** Actualiza un evento; $organizadorId limita la operación a los eventos propios. */
    public function actualizarEvento(string $accessToken, string $id, array $datos, ?string $organizadorId = null): Response
    {
        $filtros = ['id' => 'eq.' . $id];
        if ($organizadorId !== null) {
            $filtros['organizador_id'] = 'eq.' . $organizadorId;
        }

        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->patch('/rest/v1/eventos?' . http_build_query($filtros), $datos);
    }

    public function todosLosEventos(string $accessToken): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/eventos', [
            'select' => '*,tipos_evento(nombre),usuarios(nombre)',
            'order' => 'creado_en.desc',
        ]);
    }

    public function todosLosUsuarios(string $accessToken): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/usuarios', [
            'select' => 'id,nombre,email,telefono,rol,creado_en',
            'order' => 'creado_en.desc',
        ]);
    }

    public function actualizarRolUsuario(string $accessToken, string $usuarioId, string $rol): Response
    {
        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->patch('/rest/v1/usuarios?' . http_build_query(['id' => 'eq.' . $usuarioId, 'select' => 'id,rol']), ['rol' => $rol]);
    }

    /* ---------------------------------------------------------------
     |  Listado público con filtros, orden y paginación
     |---------------------------------------------------------------*/

    /** El total de resultados llega en la cabecera Content-Range (Prefer: count=exact). */
    public function eventosListado(array $filtros, int $pagina, int $porPagina): Response
    {
        $consulta = [
            'select' => '*,tipos_evento(nombre),fotos_evento(url,orden)',
            'estado' => 'eq.publicado',
            'limit' => $porPagina,
            'offset' => max(0, ($pagina - 1) * $porPagina),
            'order' => match ($filtros['orden'] ?? 'proximos') {
                'precio_asc' => 'precio.asc,fecha_inicio.asc',
                'precio_desc' => 'precio.desc,fecha_inicio.asc',
                'recientes' => 'creado_en.desc',
                default => 'fecha_inicio.asc',
            },
        ];

        $busqueda = !empty($filtros['q']) ? $this->limpiarBusqueda($filtros['q']) : '';
        if ($busqueda !== '') {
            $consulta['nombre'] = 'ilike.*' . $busqueda . '*';
        }
        if (!empty($filtros['tipo'])) {
            $consulta['tipo_evento_id'] = 'eq.' . $filtros['tipo'];
        }
        if (isset($filtros['precio']) && $filtros['precio'] !== '') {
            $consulta['precio'] = 'lte.' . $filtros['precio'];
        }

        // Nunca se muestran eventos pasados: el límite inferior es siempre "ahora",
        // incluso con filtro de fecha (p. ej. "Hoy" no incluye lo que ya ocurrió hoy).
        $ahora = Reglas::ahoraParaConsulta();

        [$desde, $hasta] = $this->rangoDeFecha($filtros['fecha'] ?? '');
        if ($desde !== null) {
            $consulta['and'] = '(fecha_inicio.gte.' . max($desde, $ahora) . ',fecha_inicio.lt.' . $hasta . ')';
        } else {
            $consulta['fecha_inicio'] = 'gte.' . $ahora;
        }

        return $this->client()
            ->withToken($this->key)
            ->withHeaders(['Prefer' => 'count=exact'])
            ->get('/rest/v1/eventos', $consulta);
    }

    /** @return array{0: ?string, 1: ?string} límites [desde, hasta) en UTC. */
    private function rangoDeFecha(string $clave): array
    {
        // Los límites usan la fecha local de los eventos (las horas se guardan tal cual se escriben).
        $hoy = \Carbon\Carbon::parse(Reglas::ahoraEventos()->format('Y-m-d'), 'UTC');
        $inicioMes = $hoy->copy()->startOfMonth();

        $rango = match ($clave) {
            'hoy' => [$hoy, $hoy->copy()->addDay()],
            'semana' => [$hoy, $hoy->copy()->addDays(7)],
            'mes' => [$hoy, $inicioMes->copy()->addMonth()],
            'proximo_mes' => [$inicioMes->copy()->addMonth(), $inicioMes->copy()->addMonths(2)],
            default => null,
        };

        if ($rango === null) {
            return [null, null];
        }

        return [$rango[0]->format('Y-m-d\TH:i:s\Z'), $rango[1]->format('Y-m-d\TH:i:s\Z')];
    }

    /* ---------------------------------------------------------------
     |  Reservas: reserva pendiente -> pago -> cancelación
     |  (funciones SQL reservar_entradas, pagar_reserva, cancelar_reserva)
     |---------------------------------------------------------------*/

    public function reservarEntradas(string $accessToken, string $eventoId, int $cantidad): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/reservar_entradas', [
            'p_evento_id' => $eventoId,
            'p_cantidad' => $cantidad,
        ]);
    }

    /** El monto lo toma la base de datos de la reserva; aquí solo viajan método y referencia. */
    public function pagarReserva(string $accessToken, string $reservaId, string $metodo, ?string $referencia): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/pagar_reserva', [
            'p_reserva_id' => $reservaId,
            'p_metodo' => $metodo,
            'p_referencia' => $referencia,
        ]);
    }

    public function cancelarReserva(string $accessToken, string $reservaId): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/cancelar_reserva', [
            'p_reserva_id' => $reservaId,
        ]);
    }

    public function reserva(string $accessToken, string $reservaId): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/reservas', [
            'select' => '*,eventos(id,nombre,ubicacion,fecha_inicio,estado,tipos_evento(nombre),fotos_evento(url,orden)),pagos(monto,metodo,estado,referencia,pagado_en)',
            'id' => 'eq.' . $reservaId,
            'limit' => 1,
        ]);
    }

    /** Reservas recibidas en los eventos del organizador autenticado (función SQL reservas_recibidas). */
    public function reservasRecibidas(string $accessToken): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/rpc/reservas_recibidas');
    }

    /* ---------------------------------------------------------------
     |  Fotografías del evento (Supabase Storage + tabla fotos_evento)
     |---------------------------------------------------------------*/

    public const BUCKET_FOTOS = 'eventos';

    public function urlPublicaFoto(string $ruta): string
    {
        return rtrim((string) $this->url, '/') . '/storage/v1/object/public/' . self::BUCKET_FOTOS . '/' . $ruta;
    }

    /** Ruta dentro del bucket a partir de la URL pública; null si la URL no es de nuestro bucket. */
    public function rutaDeFoto(string $url): ?string
    {
        $prefijo = $this->urlPublicaFoto('');

        return str_starts_with($url, $prefijo) ? substr($url, strlen($prefijo)) : null;
    }

    public function subirFoto(string $accessToken, string $ruta, string $contenido, string $mime): Response
    {
        return $this->clienteUsuario($accessToken)
            ->timeout(40)
            ->withBody($contenido, $mime)
            ->post('/storage/v1/object/' . self::BUCKET_FOTOS . '/' . $ruta);
    }

    public function eliminarObjetoFoto(string $accessToken, string $ruta): Response
    {
        return $this->clienteUsuario($accessToken)
            ->delete('/storage/v1/object/' . self::BUCKET_FOTOS . '/' . $ruta);
    }

    public function crearFoto(string $accessToken, string $eventoId, string $url, int $orden): Response
    {
        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->post('/rest/v1/fotos_evento', ['evento_id' => $eventoId, 'url' => $url, 'orden' => $orden]);
    }

    public function fotosDeEvento(string $accessToken, string $eventoId): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/fotos_evento', [
            'select' => 'id,url,orden',
            'evento_id' => 'eq.' . $eventoId,
            'order' => 'orden.asc',
        ]);
    }

    public function eliminarFoto(string $accessToken, string $fotoId, string $eventoId): Response
    {
        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->delete('/rest/v1/fotos_evento?' . http_build_query(['id' => 'eq.' . $fotoId, 'evento_id' => 'eq.' . $eventoId]));
    }

    public function actualizarOrdenFoto(string $accessToken, string $fotoId, int $orden): Response
    {
        return $this->clienteUsuario($accessToken)
            ->patch('/rest/v1/fotos_evento?' . http_build_query(['id' => 'eq.' . $fotoId]), ['orden' => $orden]);
    }

    /* ---------------------------------------------------------------
     |  Administración (cada función SQL comprueba que el llamador sea administrador)
     |---------------------------------------------------------------*/

    public function adminResumen(string $accessToken): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/rpc/admin_resumen');
    }

    public function adminReservas(string $accessToken): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/rpc/admin_reservas');
    }

    public function adminPagos(string $accessToken): Response
    {
        return $this->clienteUsuario($accessToken)->get('/rest/v1/rpc/admin_pagos');
    }

    public function adminActualizarPago(string $accessToken, string $pagoId, string $estado): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/admin_actualizar_pago', [
            'p_pago_id' => $pagoId,
            'p_estado' => $estado,
        ]);
    }

    public function adminEliminarReserva(string $accessToken, string $reservaId): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/admin_eliminar_reserva', [
            'p_reserva_id' => $reservaId,
        ]);
    }

    public function adminEliminarUsuario(string $accessToken, string $usuarioId): Response
    {
        return $this->clienteUsuario($accessToken)->post('/rest/v1/rpc/admin_eliminar_usuario', [
            'p_usuario_id' => $usuarioId,
        ]);
    }

    /** Solo un administrador puede borrar eventos (política RLS); con reservas la base lo rechaza. */
    public function eliminarEvento(string $accessToken, string $eventoId): Response
    {
        return $this->clienteUsuario($accessToken)
            ->withHeaders(['Prefer' => 'return=representation'])
            ->delete('/rest/v1/eventos?' . http_build_query(['id' => 'eq.' . $eventoId]));
    }

}
