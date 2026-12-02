<?php

namespace App\Http\Controllers;

use App\Services\SupabaseService;
use App\Support\Reglas;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;

class PerfilController extends Controller
{
    public function editar(Request $request, SupabaseService $supabase): View
    {
        try {
            $respuesta = $supabase->perfil(
                $request->session()->get('usuario.id'),
                $request->session()->get('access_token')
            );
        } catch (ConnectionException) {
            abort(503, 'No se pudo cargar tu perfil. Inténtalo nuevamente.');
        }

        $perfil = $respuesta->successful() ? ($respuesta->json()[0] ?? []) : [];

        return view('perfil.editar', [
            'perfil' => $perfil + [
                'nombre' => $request->session()->get('usuario.nombre'),
                'email' => $request->session()->get('usuario.email'),
                'telefono' => null,
            ],
        ]);
    }

    public function actualizar(Request $request, SupabaseService $supabase): RedirectResponse
    {
        // Solo se aceptan estos campos: el rol, el correo y el id nunca se toman del formulario.
        $datos = $request->validate([
            'nombre' => Reglas::nombre(),
            'telefono' => Reglas::telefono(),
            'contrasena' => ['required', 'string'],
        ], [
            'contrasena.required' => 'Confirma los cambios con tu contraseña.',
        ] + Reglas::mensajes());

        $conservar = $request->only('nombre', 'telefono');

        // El correo sale de la sesión del servidor, no del formulario.
        try {
            $contrasenaCorrecta = $supabase->verificarContrasena(
                $request->session()->get('usuario.email'),
                $datos['contrasena']
            );
        } catch (ConnectionException|RuntimeException $e) {
            Log::warning('No se pudo verificar la contraseña para editar el perfil: ' . $e->getMessage());

            return back()->withInput($conservar)->withErrors([
                'perfil' => 'No se pudo verificar tu contraseña en este momento. Inténtalo nuevamente.',
            ]);
        }

        if (!$contrasenaCorrecta) {
            return back()->withInput($conservar)->withErrors(['contrasena' => 'La contraseña es incorrecta.']);
        }

        try {
            $respuesta = $supabase->actualizarPerfil(
                $request->session()->get('access_token'),
                $request->session()->get('usuario.id'),
                ['nombre' => trim($datos['nombre']), 'telefono' => trim($datos['telefono'])]
            );
        } catch (ConnectionException) {
            return back()->withInput($conservar)->withErrors([
                'perfil' => 'No se pudo conectar con el servicio. Inténtalo nuevamente.',
            ]);
        }

        // PostgREST devuelve [] si RLS no deja modificar ninguna fila.
        if (!$respuesta->successful() || empty($respuesta->json())) {
            return back()->withInput($conservar)->withErrors(['perfil' => 'No se pudieron guardar los cambios.']);
        }

        $request->session()->put('usuario.nombre', trim($datos['nombre']));

        return redirect()->route('perfil.editar')->with('mensaje', 'Tus datos se actualizaron correctamente.');
    }
}
