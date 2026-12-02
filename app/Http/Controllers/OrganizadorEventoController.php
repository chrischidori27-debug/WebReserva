<?php

namespace App\Http\Controllers;

use App\Services\SupabaseService;
use App\Support\Reglas;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OrganizadorEventoController extends Controller
{
    /** Máximo de fotografías por evento. */
    private const MAX_FOTOS = 5;

    /** Resumen del organizador: estadísticas, próximos eventos y últimas reservas recibidas. */
    public function resumen(Request $request, SupabaseService $supabase): View
    {
        [$eventos, $error] = $this->cargarEventos($request, $supabase);
        [$recibidas, $errorReservas] = $this->cargarReservasRecibidas($request, $supabase);

        $proximos = collect($eventos)
            ->filter(fn ($e) => $e['estado'] === 'publicado' && \Carbon\Carbon::parse($e['fecha_fin'])->isFuture())
            ->sortBy('fecha_inicio')
            ->take(4)
            ->values()
            ->all();

        return view('organizador.resumen', [
            'estadisticas' => $this->estadisticas($eventos),
            'proximos' => $proximos,
            'reservas' => array_slice($recibidas, 0, 5),
            'error' => $error || $errorReservas,
        ]);
    }

    public function index(Request $request, SupabaseService $supabase): View
    {
        [$eventos, $error] = $this->cargarEventos($request, $supabase);

        $busqueda = trim((string) $request->query('q', ''));
        $visibles = $busqueda === ''
            ? $eventos
            : array_values(array_filter(
                $eventos,
                fn ($e) => mb_stripos($e['nombre'] ?? '', $busqueda) !== false
            ));

        return view('organizador.index', [
            'eventos' => $visibles,
            'estadisticas' => $this->estadisticas($eventos),
            'busqueda' => $busqueda,
            'error' => $error,
        ]);
    }

    /** Reservas recibidas en todos los eventos propios (función SQL reservas_recibidas). */
    public function reservas(Request $request, SupabaseService $supabase): View
    {
        [$recibidas, $error] = $this->cargarReservasRecibidas($request, $supabase);

        return view('organizador.reservas', ['reservas' => $recibidas, 'error' => $error]);
    }

    public function crear(Request $request, SupabaseService $supabase): View
    {
        return view('organizador.formulario', [
            'evento' => null,
            'categorias' => $this->categorias($supabase),
            'pedirTelefono' => $this->perfilSinTelefono($request),
            'telefonoPerfil' => $request->attributes->get('perfil')['telefono'] ?? null,
        ]);
    }

    public function guardar(Request $request, SupabaseService $supabase): RedirectResponse
    {
        $pedirTelefono = $this->perfilSinTelefono($request);
        $datos = $this->validar($request, 0, $pedirTelefono);

        // El teléfono es del perfil del usuario, no de la tabla eventos.
        $telefono = Arr::pull($datos, 'telefono');
        $archivos = Arr::pull($datos, 'fotos') ?? [];
        $datos['estado'] = $this->estadoFinal(Arr::pull($datos, 'accion'), $datos['estado'] ?? null);

        if ($pedirTelefono) {
            try {
                $perfil = $supabase->actualizarTelefono(
                    $request->session()->get('access_token'),
                    $request->session()->get('usuario.id'),
                    $telefono
                );
            } catch (ConnectionException) {
                return back()->withInput()->withErrors(['evento' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
            }

            if (!$perfil->successful() || empty($perfil->json())) {
                return back()->withInput()->withErrors(['evento' => 'No se pudo guardar tu teléfono de contacto.']);
            }
        }

        // organizador_id sale de la sesion del servidor; entradas_vendidas lo gestiona la BD.
        $datos['organizador_id'] = $request->session()->get('usuario.id');

        try {
            $respuesta = $supabase->crearEvento($request->session()->get('access_token'), $datos);
        } catch (ConnectionException) {
            return back()->withInput()->withErrors(['evento' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful()) {
            return back()->withInput()->withErrors(['evento' => 'No se pudo crear el evento. Revisa los datos e inténtalo nuevamente.']);
        }

        $eventoId = is_array($respuesta->json()) ? ($respuesta->json()[0]['id'] ?? null) : null;
        $fallidas = ($eventoId && $archivos) ? $this->subirFotos($request, $supabase, $eventoId, $archivos, 0) : 0;

        if ($fallidas > 0) {
            return redirect()->route('organizador.eventos.editar', $eventoId)
                ->with('mensaje', 'Evento creado correctamente.')
                ->withErrors(['fotos' => "No se pudieron subir {$fallidas} fotografía(s). Inténtalo de nuevo desde aquí."]);
        }

        return redirect()->route('organizador.eventos')->with('mensaje', 'Evento creado correctamente.');
    }

    /** Lista de personas con reservas en un evento propio (datos obtenidos con la función SQL asistentes_evento). */
    public function asistentes(Request $request, SupabaseService $supabase, string $id): View
    {
        $evento = $this->eventoPropio($request, $supabase, $id);

        try {
            $respuesta = $supabase->asistentesDeEvento($request->session()->get('access_token'), $id);
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar los asistentes. Inténtalo nuevamente.');
        }

        $asistentes = $respuesta->successful() ? $respuesta->json() : [];

        return view('organizador.asistentes', [
            'evento' => $evento,
            'asistentes' => is_array($asistentes) ? $asistentes : [],
            'error' => !$respuesta->successful(),
        ]);
    }

    public function editar(Request $request, SupabaseService $supabase, string $id): View
    {
        return view('organizador.formulario', [
            'evento' => $this->eventoPropio($request, $supabase, $id),
            'categorias' => $this->categorias($supabase),
            'pedirTelefono' => false,
            'telefonoPerfil' => $request->attributes->get('perfil')['telefono'] ?? null,
        ]);
    }

    public function actualizar(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        $evento = $this->eventoPropio($request, $supabase, $id);
        $datos = $this->validar($request, (int) ($evento['entradas_vendidas'] ?? 0), false, $evento['fecha_inicio'] ?? null);

        $archivos = Arr::pull($datos, 'fotos') ?? [];
        $existentes = count($evento['fotos_evento'] ?? []);

        if ($existentes + count($archivos) > self::MAX_FOTOS) {
            return back()->withInput()->withErrors([
                'fotos' => 'Un evento admite hasta ' . self::MAX_FOTOS . " fotografías (ya tiene {$existentes}).",
            ]);
        }

        // Un evento finalizado conserva su estado: el organizador solo alterna borrador, publicado y cancelado.
        $estado = $this->estadoFinal(Arr::pull($datos, 'accion'), $datos['estado'] ?? null);
        if (($evento['estado'] ?? '') === 'finalizado') {
            unset($datos['estado']);
        } else {
            $datos['estado'] = $estado;
        }

        try {
            $respuesta = $supabase->actualizarEvento(
                $request->session()->get('access_token'),
                $id,
                $datos,
                $request->session()->get('usuario.id')
            );
        } catch (ConnectionException) {
            return back()->withInput()->withErrors(['evento' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful() || empty($respuesta->json())) {
            return back()->withInput()->withErrors(['evento' => 'No se pudo actualizar el evento.']);
        }

        $ultimoOrden = collect($evento['fotos_evento'] ?? [])->max('orden');
        $fallidas = $archivos
            ? $this->subirFotos($request, $supabase, $id, $archivos, $ultimoOrden === null ? 0 : (int) $ultimoOrden + 1)
            : 0;

        if ($fallidas > 0) {
            return redirect()->route('organizador.eventos.editar', $id)
                ->with('mensaje', 'Evento actualizado correctamente.')
                ->withErrors(['fotos' => "No se pudieron subir {$fallidas} fotografía(s). Inténtalo de nuevo."]);
        }

        return redirect()->route('organizador.eventos')->with('mensaje', 'Evento actualizado correctamente.');
    }

    public function cambiarEstado(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', 'in:borrador,publicado,cancelado'],
        ]);

        $this->eventoPropio($request, $supabase, $id);

        try {
            $respuesta = $supabase->actualizarEvento(
                $request->session()->get('access_token'),
                $id,
                ['estado' => $datos['estado']],
                $request->session()->get('usuario.id')
            );
        } catch (ConnectionException) {
            return back()->withErrors(['evento' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful() || empty($respuesta->json())) {
            return back()->withErrors(['evento' => 'No se pudo cambiar el estado del evento.']);
        }

        return back()->with('mensaje', 'Estado del evento actualizado.');
    }

    /** Quita una fotografía del evento (tabla fotos_evento y archivo del bucket). */
    public function eliminarFoto(Request $request, SupabaseService $supabase, string $id, string $foto): RedirectResponse
    {
        $this->eventoPropio($request, $supabase, $id);
        $token = $request->session()->get('access_token');

        try {
            $registro = collect($this->fotosDe($supabase, $token, $id))->firstWhere('id', $foto);
            abort_if(!$registro, 404);

            $respuesta = $supabase->eliminarFoto($token, $foto, $id);

            if (!$respuesta->successful() || empty($respuesta->json())) {
                return back()->withErrors(['fotos' => 'No se pudo quitar la fotografía.']);
            }

            $ruta = $supabase->rutaDeFoto((string) ($registro['url'] ?? ''));
            if ($ruta !== null) {
                try {
                    $supabase->eliminarObjetoFoto($token, $ruta);
                } catch (ConnectionException) {
                    Log::warning('El registro de la foto se eliminó pero no se pudo borrar el archivo del bucket.');
                }
            }
        } catch (ConnectionException) {
            return back()->withErrors(['fotos' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        return back()->with('mensaje', 'Fotografía eliminada.');
    }

    /** Cambia el orden de la galería: la foto elegida pasa a ser la principal (orden 0). */
    public function fotoPrincipal(Request $request, SupabaseService $supabase, string $id, string $foto): RedirectResponse
    {
        $this->eventoPropio($request, $supabase, $id);
        $token = $request->session()->get('access_token');

        try {
            $fotos = $this->fotosDe($supabase, $token, $id);
            abort_if(!collect($fotos)->contains('id', $foto), 404);

            $orden = collect($fotos)->sortBy(fn ($f) => $f['id'] === $foto ? -1 : (int) $f['orden'])->values();

            foreach ($orden as $posicion => $registro) {
                if ((int) $registro['orden'] !== $posicion) {
                    $supabase->actualizarOrdenFoto($token, $registro['id'], $posicion);
                }
            }
        } catch (ConnectionException) {
            return back()->withErrors(['fotos' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        return back()->with('mensaje', 'Fotografía principal actualizada.');
    }

    /* ---------------------------------------------------------------
     |  Apoyo
     |---------------------------------------------------------------*/

    /** @return array{0: array, 1: bool} [eventos, hubo error] */
    private function cargarEventos(Request $request, SupabaseService $supabase): array
    {
        try {
            $respuesta = $supabase->eventosDeOrganizador(
                $request->session()->get('access_token'),
                $request->session()->get('usuario.id')
            );
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar tus eventos. Inténtalo nuevamente.');
        }

        return [$respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : [], !$respuesta->successful()];
    }

    /** @return array{0: array, 1: bool} [reservas, hubo error] */
    private function cargarReservasRecibidas(Request $request, SupabaseService $supabase): array
    {
        try {
            $respuesta = $supabase->reservasRecibidas($request->session()->get('access_token'));
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar las reservas recibidas. Inténtalo nuevamente.');
        }

        return [$respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : [], !$respuesta->successful()];
    }

    /** Eventos publicados, entradas vendidas e ingresos estimados (precio por entradas vendidas). */
    private function estadisticas(array $eventos): array
    {
        $vigentes = array_filter($eventos, fn ($e) => in_array($e['estado'] ?? '', ['publicado', 'finalizado'], true));

        return [
            'publicados' => count(array_filter($eventos, fn ($e) => ($e['estado'] ?? '') === 'publicado')),
            'vendidas' => (int) array_sum(array_map(fn ($e) => (int) ($e['entradas_vendidas'] ?? 0), $eventos)),
            'ingresos' => (float) array_sum(array_map(
                fn ($e) => (float) ($e['precio'] ?? 0) * (int) ($e['entradas_vendidas'] ?? 0),
                $vigentes
            )),
        ];
    }

    private function estadoFinal(?string $accion, ?string $estadoSeleccionado): string
    {
        return match ($accion) {
            'publicar' => 'publicado',
            'borrador' => 'borrador',
            default => $estadoSeleccionado ?: 'borrador',
        };
    }

    /** @return int cantidad de fotografías que no se pudieron guardar */
    private function subirFotos(Request $request, SupabaseService $supabase, string $eventoId, array $archivos, int $ordenInicial): int
    {
        $token = $request->session()->get('access_token');
        $usuarioId = $request->session()->get('usuario.id');
        $fallidas = 0;

        foreach (array_values($archivos) as $posicion => $archivo) {
            // El nombre y la extensión los decide el servidor; nunca se usa el nombre enviado por el cliente.
            $esPng = $archivo->guessExtension() === 'png';
            $ruta = $usuarioId . '/' . $eventoId . '/' . Str::uuid() . ($esPng ? '.png' : '.jpg');

            try {
                $subida = $supabase->subirFoto($token, $ruta, $archivo->get(), $esPng ? 'image/png' : 'image/jpeg');

                if (!$subida->successful()) {
                    Log::warning('No se pudo subir una fotografía al bucket.', ['status' => $subida->status()]);
                    $fallidas++;
                    continue;
                }

                $registro = $supabase->crearFoto($token, $eventoId, $supabase->urlPublicaFoto($ruta), $ordenInicial + $posicion);

                if (!$registro->successful()) {
                    Log::warning('No se pudo registrar la fotografía en fotos_evento.', ['status' => $registro->status()]);
                    $supabase->eliminarObjetoFoto($token, $ruta);
                    $fallidas++;
                }
            } catch (ConnectionException) {
                $fallidas++;
            }
        }

        return $fallidas;
    }

    private function fotosDe(SupabaseService $supabase, string $token, string $eventoId): array
    {
        $respuesta = $supabase->fotosDeEvento($token, $eventoId);

        return $respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : [];
    }

    /** El middleware 'rol' deja el perfil verificado en la petición; sin teléfono no hay forma de contacto. */
    private function perfilSinTelefono(Request $request): bool
    {
        return empty($request->attributes->get('perfil')['telefono'] ?? null);
    }

    private function validar(Request $request, int $entradasVendidas = 0, bool $pedirTelefono = false, ?string $inicioOriginal = null): array
    {
        $reglas = [
            'nombre' => Reglas::nombre(150),
            'tipo_evento_id' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'ubicacion' => ['required', 'string', 'max:200'],
            'fecha_inicio' => ['bail', 'required', 'date', Reglas::fechaFutura($inicioOriginal)],
            'fecha_fin' => ['required', 'date', 'after:fecha_inicio'],
            'precio' => ['required', 'numeric', 'min:0', 'max:100000'],
            'cupo' => ['required', 'integer', 'min:' . max(1, $entradasVendidas), 'max:100000'],
            // El organizador solo elige estos estados; "finalizado" lo gestiona un administrador.
            'estado' => ['nullable', 'in:borrador,publicado,cancelado'],
            'accion' => ['nullable', 'in:borrador,publicar,guardar'],
            'fotos' => ['nullable', 'array', 'max:' . self::MAX_FOTOS],
            'fotos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:4096'],
        ];

        if ($pedirTelefono) {
            $reglas['telefono'] = Reglas::telefono();
        }

        return $request->validate($reglas, [
            'nombre.required' => 'Ingresa el nombre del evento.',
            'nombre.min' => 'El nombre del evento debe tener al menos ' . Reglas::NOMBRE_MIN . ' caracteres.',
            'fecha_inicio.required' => 'Indica la fecha y hora de inicio.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la de inicio.',
            'cupo.min' => $entradasVendidas > 0
                ? "El cupo no puede ser menor a las entradas ya vendidas ({$entradasVendidas})."
                : 'El cupo debe ser al menos 1.',
            'telefono.required' => 'Ingresa un teléfono de contacto para los asistentes.',
            'fotos.max' => 'Puedes subir hasta ' . self::MAX_FOTOS . ' fotografías por evento.',
            'fotos.*.mimes' => 'Las fotografías deben ser JPG o PNG.',
            'fotos.*.max' => 'Cada fotografía puede pesar hasta 4 MB.',
            'fotos.*.file' => 'No se pudo leer una de las fotografías.',
        ] + Reglas::mensajes());
    }

    private function categorias(SupabaseService $supabase): array
    {
        try {
            $respuesta = $supabase->consultar('tipos_evento');

            return $respuesta->successful() ? $respuesta->json() : [];
        } catch (ConnectionException) {
            return [];
        }
    }

    /** Devuelve el evento solo si pertenece al organizador autenticado; si no, 404. */
    private function eventoPropio(Request $request, SupabaseService $supabase, string $id): array
    {
        try {
            $respuesta = $supabase->evento($id, $request->session()->get('access_token'));
        } catch (ConnectionException) {
            abort(503, 'No se pudo cargar el evento. Inténtalo nuevamente.');
        }

        $evento = $respuesta->successful() ? ($respuesta->json()[0] ?? null) : null;

        abort_if(!$evento || ($evento['organizador_id'] ?? null) !== $request->session()->get('usuario.id'), 404);

        return $evento;
    }
}
