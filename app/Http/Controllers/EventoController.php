<?php

namespace App\Http\Controllers;

use App\Services\SupabaseService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventoController extends Controller
{
    public function inicio(Request $request, SupabaseService $supabase): View
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/'],
        ]);

        $categorias = [];
        $eventos = [];
        $errorServicio = false;

        try {
            $respuestaCategorias = $supabase->consultar('tipos_evento');
            $respuestaEventos = $supabase->eventosPublicos($filtros['q'] ?? null, $filtros['tipo'] ?? null);

            $categorias = $respuestaCategorias->successful() ? $respuestaCategorias->json() : [];
            $eventos = $respuestaEventos->successful() ? $respuestaEventos->json() : [];
            $errorServicio = !$respuestaEventos->successful();
        } catch (ConnectionException) {
            $errorServicio = true;
        }

        return view('inicio', [
            'categorias' => $categorias,
            'eventos' => $eventos,
            'filtros' => $filtros,
            'errorServicio' => $errorServicio,
        ]);
    }

    /** Listado completo con filtros (nombre, categoría, fecha y precio máximo), orden y paginación. */
    public function listado(Request $request, SupabaseService $supabase): View
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/'],
            'fecha' => ['nullable', 'in:hoy,semana,mes,proximo_mes'],
            'precio' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'orden' => ['nullable', 'in:proximos,precio_asc,precio_desc,recientes'],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $porPagina = 6;
        $pagina = (int) ($filtros['pagina'] ?? 1);
        $categorias = [];
        $eventos = [];
        $total = 0;
        $errorServicio = false;

        try {
            $respuestaCategorias = $supabase->consultar('tipos_evento');
            $respuestaEventos = $supabase->eventosListado($filtros, $pagina, $porPagina);

            $categorias = $respuestaCategorias->successful() ? $respuestaCategorias->json() : [];

            if ($respuestaEventos->successful()) {
                $eventos = $respuestaEventos->json();
                $total = preg_match('#/(\d+)$#', (string) $respuestaEventos->header('Content-Range'), $coincidencia)
                    ? (int) $coincidencia[1]
                    : count($eventos);
            } else {
                // 416 = se pidió una página más allá del último resultado: no es un error del servicio.
                $errorServicio = $respuestaEventos->status() !== 416;
            }
        } catch (ConnectionException) {
            $errorServicio = true;
        }

        return view('eventos.listado', [
            'categorias' => $categorias,
            'eventos' => $eventos,
            'filtros' => $filtros,
            'total' => $total,
            'pagina' => $pagina,
            'totalPaginas' => max(1, (int) ceil($total / $porPagina)),
            'errorServicio' => $errorServicio,
        ]);
    }

    public function detalle(Request $request, SupabaseService $supabase, string $id): View
    {
        try {
            $respuesta = $supabase->evento($id, $request->session()->get('access_token'));
        } catch (ConnectionException) {
            abort(503, 'No se pudo cargar el evento. Inténtalo nuevamente.');
        }

        $evento = $respuesta->successful() ? ($respuesta->json()[0] ?? null) : null;

        // Un evento no publicado solo debe verse a traves de las politicas RLS (organizador/admin).
        abort_if(!$evento, 404);

        // El contacto del organizador solo se muestra a usuarios con sesión (lo comprueba también la función SQL).
        $contacto = null;
        $token = $request->session()->get('access_token');

        if ($token) {
            try {
                $respuestaContacto = $supabase->contactoOrganizador($token, $id);
                $contacto = $respuestaContacto->successful() ? ($respuestaContacto->json()[0] ?? null) : null;
            } catch (ConnectionException) {
                $contacto = null;
            }
        }

        return view('eventos.detalle', ['evento' => $evento, 'contacto' => $contacto]);
    }
}
