<?php

namespace App\Http\Controllers;

use App\Services\SupabaseService;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminController extends Controller
{
    /** Resumen de la plataforma: totales, reservas de la última semana, actividad reciente y usuarios. */
    public function panel(Request $request, SupabaseService $supabase): View
    {
        $token = $request->session()->get('access_token');

        try {
            $resumen = $supabase->adminResumen($token);
            $usuarios = $supabase->todosLosUsuarios($token);
        } catch (ConnectionException) {
            abort(503, 'No se pudo cargar el panel. Inténtalo nuevamente.');
        }

        $datos = $resumen->successful() && is_array($resumen->json()) ? $resumen->json() : [];
        $porDia = $datos['reservas_por_dia'] ?? [];
        $maximo = max(1, (int) collect($porDia)->max('total'));
        $letras = ['D', 'L', 'M', 'X', 'J', 'V', 'S'];

        $barras = collect($porDia)->map(fn ($d) => [
            'etiqueta' => $letras[Carbon::parse($d['dia'])->dayOfWeek],
            'total' => (int) $d['total'],
            'altura' => max(4, (int) round(((int) $d['total'] / $maximo) * 100)),
        ])->all();

        return view('admin.panel', [
            'resumen' => $datos,
            'barras' => $barras,
            'actividad' => $datos['actividad'] ?? [],
            'usuarios' => array_slice($usuarios->successful() ? $usuarios->json() : [], 0, 5),
            'error' => !$resumen->successful() || !$usuarios->successful(),
        ]);
    }

    public function usuarios(Request $request, SupabaseService $supabase): View
    {
        try {
            $respuesta = $supabase->todosLosUsuarios($request->session()->get('access_token'));
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar los usuarios. Inténtalo nuevamente.');
        }

        return view('admin.usuarios', [
            'usuarios' => $respuesta->successful() ? $respuesta->json() : [],
            'error' => !$respuesta->successful(),
        ]);
    }

    public function eventos(Request $request, SupabaseService $supabase): View
    {
        try {
            $respuesta = $supabase->todosLosEventos($request->session()->get('access_token'));
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar los eventos. Inténtalo nuevamente.');
        }

        return view('admin.eventos', [
            'eventos' => $respuesta->successful() ? $respuesta->json() : [],
            'error' => !$respuesta->successful(),
        ]);
    }

    public function reservas(Request $request, SupabaseService $supabase): View
    {
        try {
            $respuesta = $supabase->adminReservas($request->session()->get('access_token'));
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar las reservas. Inténtalo nuevamente.');
        }

        return view('admin.reservas', [
            'reservas' => $respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : [],
            'error' => !$respuesta->successful(),
        ]);
    }

    public function pagos(Request $request, SupabaseService $supabase): View
    {
        try {
            $respuesta = $supabase->adminPagos($request->session()->get('access_token'));
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar los pagos. Inténtalo nuevamente.');
        }

        return view('admin.pagos', [
            'pagos' => $respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : [],
            'error' => !$respuesta->successful(),
        ]);
    }

    public function cambiarEstadoEvento(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', 'in:borrador,publicado,cancelado,finalizado'],
        ]);

        return $this->aplicar(
            fn () => $supabase->actualizarEvento($request->session()->get('access_token'), $id, ['estado' => $datos['estado']]),
            'Estado del evento actualizado.',
            'No se pudo cambiar el estado del evento.'
        );
    }

    /** Elimina un evento; si tiene reservas la base de datos lo rechaza y se sugiere cancelarlo. */
    public function eliminarEvento(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        return $this->aplicar(
            fn () => $supabase->eliminarEvento($request->session()->get('access_token'), $id),
            'Evento eliminado.',
            'No se pudo eliminar el evento. Si ya tiene reservas, cancélalo en lugar de eliminarlo.'
        );
    }

    public function cambiarRol(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        $datos = $request->validate([
            'rol' => ['required', 'in:usuario,administrador'],
        ]);

        // Un administrador no puede quitarse su propio rol por accidente.
        if ($id === $request->session()->get('usuario.id')) {
            return back()->withErrors(['admin' => 'No puedes cambiar tu propio rol.']);
        }

        return $this->aplicar(
            fn () => $supabase->actualizarRolUsuario(
                $request->session()->get('access_token'),
                $id,
                $datos['rol']
            ),
            'Rol actualizado.',
            'No se pudo cambiar el rol del usuario.'
        );
    }

    public function eliminarUsuario(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        if ($id === $request->session()->get('usuario.id')) {
            return back()->withErrors(['admin' => 'No puedes eliminar tu propia cuenta.']);
        }

        return $this->aplicarRpc(
            fn () => $supabase->adminEliminarUsuario($request->session()->get('access_token'), $id),
            'Cuenta eliminada.',
            'No se pudo eliminar la cuenta'
        );
    }

    public function eliminarReserva(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        return $this->aplicarRpc(
            fn () => $supabase->adminEliminarReserva($request->session()->get('access_token'), $id),
            'Reserva eliminada.',
            'No se pudo eliminar la reserva'
        );
    }

    public function actualizarPago(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', 'in:pendiente,pagado,fallido,reembolsado'],
        ]);

        return $this->aplicarRpc(
            fn () => $supabase->adminActualizarPago($request->session()->get('access_token'), $id, $datos['estado']),
            'Estado del pago actualizado.',
            'No se pudo actualizar el pago'
        );
    }

    /** Operaciones por PostgREST: [] significa que RLS no dejó modificar ninguna fila. */
    private function aplicar(callable $operacion, string $exito, string $fallo): RedirectResponse
    {
        try {
            $respuesta = $operacion();
        } catch (ConnectionException) {
            return back()->withErrors(['admin' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful() || empty($respuesta->json())) {
            return back()->withErrors(['admin' => $fallo]);
        }

        return back()->with('mensaje', $exito);
    }

    /** Operaciones por funciones SQL: el mensaje de la excepción de la base de datos es legible. */
    private function aplicarRpc(callable $operacion, string $exito, string $fallo): RedirectResponse
    {
        try {
            $respuesta = $operacion();
        } catch (ConnectionException) {
            return back()->withErrors(['admin' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful()) {
            $cuerpo = $respuesta->json();
            $detalle = is_array($cuerpo) ? ($cuerpo['message'] ?? '') : '';

            return back()->withErrors(['admin' => $detalle !== '' ? $fallo . ': ' . $detalle : $fallo . '.']);
        }

        return back()->with('mensaje', $exito);
    }
}
