<?php

namespace App\Http\Controllers;

use App\Services\SupabaseService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Flujo de reserva: 1) reservar entradas (queda "pendiente"), 2) pagar (pago simulado),
 * 3) confirmación. Toda la lógica y los totales viven en funciones SQL de Supabase
 * (reservar_entradas, pagar_reserva, cancelar_reserva); aquí solo se validan los datos.
 */
class ReservaController extends Controller
{
    private const ESTADOS = ['pendiente', 'confirmada', 'cancelada'];

    /** Paso 1: crea la reserva pendiente y pasa al pago. */
    public function comprar(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        // Solo se acepta la cantidad: el precio y el total los calcula la funcion SQL.
        $datos = $request->validate([
            'cantidad' => ['required', 'integer', 'min:1', 'max:10'],
        ], [
            'cantidad.required' => 'Indica cuántas entradas deseas.',
            'cantidad.integer' => 'La cantidad debe ser un número entero.',
            'cantidad.min' => 'Debes reservar al menos 1 entrada.',
            'cantidad.max' => 'Puedes reservar hasta 10 entradas por compra.',
        ]);

        $token = $request->session()->get('access_token');

        try {
            // Un usuario no puede reservar en sus propios eventos (la base de datos también lo impide).
            $consulta = $supabase->evento($id, $token);
            $evento = $consulta->successful() ? ($consulta->json()[0] ?? null) : null;

            if ($evento && ($evento['organizador_id'] ?? null) === $request->session()->get('usuario.id')) {
                return back()->withErrors(['compra' => 'No puedes reservar entradas en tu propio evento.']);
            }

            $respuesta = $supabase->reservarEntradas($token, $id, (int) $datos['cantidad']);
        } catch (ConnectionException) {
            return back()->withErrors(['compra' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful()) {
            Log::warning('reservar_entradas rechazada', ['status' => $respuesta->status()]);

            return back()->withErrors(['compra' => $this->mensajeDeError($respuesta->json(), 'No se pudo completar la reserva')]);
        }

        $reservaId = is_array($respuesta->json()) ? ($respuesta->json()['id'] ?? null) : null;

        if (!$reservaId) {
            return redirect()->route('reservas.index')
                ->with('mensaje', 'Reserva creada. Págala desde esta lista para confirmarla.');
        }

        return redirect()->route('reservas.mostrar', $reservaId)
            ->with('mensaje', 'Entradas reservadas. Completa el pago para confirmar tu reserva.');
    }

    /** Mis reservas: filtro por estado y paginación. */
    public function index(Request $request, SupabaseService $supabase): View
    {
        $filtro = $request->validate([
            'estado' => ['nullable', 'in:' . implode(',', self::ESTADOS)],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        try {
            $respuesta = $supabase->reservasDeCliente(
                $request->session()->get('access_token'),
                $request->session()->get('usuario.id')
            );
        } catch (ConnectionException) {
            abort(503, 'No se pudieron cargar tus reservas. Inténtalo nuevamente.');
        }

        $todas = $respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : [];

        $conteo = ['todas' => count($todas)];
        foreach (self::ESTADOS as $estado) {
            $conteo[$estado] = count(array_filter($todas, fn ($r) => ($r['estado'] ?? '') === $estado));
        }

        $estado = $filtro['estado'] ?? null;
        $filtradas = $estado
            ? array_values(array_filter($todas, fn ($r) => ($r['estado'] ?? '') === $estado))
            : $todas;

        $porPagina = 8;
        $totalPaginas = max(1, (int) ceil(count($filtradas) / $porPagina));
        $pagina = min((int) ($filtro['pagina'] ?? 1), $totalPaginas);

        return view('reservas.index', [
            'reservas' => array_slice($filtradas, ($pagina - 1) * $porPagina, $porPagina),
            'error' => !$respuesta->successful(),
            'estado' => $estado,
            'conteo' => $conteo,
            'total' => count($filtradas),
            'pagina' => $pagina,
            'totalPaginas' => $totalPaginas,
        ]);
    }

    /** Paso 2 (pendiente: pago) o paso 3 (confirmada: comprobante) de una reserva propia. */
    public function mostrar(Request $request, SupabaseService $supabase, string $id): View
    {
        try {
            $respuesta = $supabase->reserva($request->session()->get('access_token'), $id);
        } catch (ConnectionException) {
            abort(503, 'No se pudo cargar la reserva. Inténtalo nuevamente.');
        }

        $reserva = $respuesta->successful() ? ($respuesta->json()[0] ?? null) : null;

        abort_if(!$reserva || ($reserva['cliente_id'] ?? null) !== $request->session()->get('usuario.id'), 404);

        return view('reservas.pago', ['reserva' => $reserva]);
    }

    public function pagar(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        $datos = $request->validate([
            'metodo' => ['required', 'in:tarjeta,transferencia,qr'],
            'referencia' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 ._-]+$/'],
        ], [
            'metodo.required' => 'Selecciona un método de pago.',
            'metodo.in' => 'Selecciona un método de pago válido.',
            'referencia.regex' => 'La referencia solo puede tener letras, números, espacios, punto, guion y guion bajo.',
        ]);

        try {
            $respuesta = $supabase->pagarReserva(
                $request->session()->get('access_token'),
                $id,
                $datos['metodo'],
                isset($datos['referencia']) ? trim($datos['referencia']) : null
            );
        } catch (ConnectionException) {
            return back()->withInput()->withErrors(['pago' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful()) {
            Log::warning('pagar_reserva rechazada', ['status' => $respuesta->status()]);

            return back()->withInput()->withErrors(['pago' => $this->mensajeDeError($respuesta->json(), 'No se pudo registrar el pago')]);
        }

        return redirect()->route('reservas.mostrar', $id)
            ->with('mensaje', 'Pago simulado registrado. Tu reserva quedó confirmada.');
    }

    public function cancelar(Request $request, SupabaseService $supabase, string $id): RedirectResponse
    {
        try {
            $respuesta = $supabase->cancelarReserva($request->session()->get('access_token'), $id);
        } catch (ConnectionException) {
            return back()->withErrors(['reserva' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.']);
        }

        if (!$respuesta->successful()) {
            Log::warning('cancelar_reserva rechazada', ['status' => $respuesta->status()]);

            return back()->withErrors(['reserva' => $this->mensajeDeError($respuesta->json(), 'No se pudo cancelar la reserva')]);
        }

        return redirect()->route('reservas.index')->with('mensaje', 'Reserva cancelada. Las entradas volvieron a estar disponibles.');
    }

    /** Mensaje legible a partir del error devuelto por la funcion SQL (RAISE EXCEPTION). */
    private function mensajeDeError(mixed $cuerpo, string $prefijo): string
    {
        $mensaje = is_array($cuerpo) ? ($cuerpo['message'] ?? '') : '';

        return $mensaje !== ''
            ? $prefijo . ': ' . $mensaje
            : $prefijo . '. Verifica el evento y la disponibilidad.';
    }
}
