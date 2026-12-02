<?php

namespace App\Http\Controllers;

use App\Services\SupabaseService;
use App\Support\Reglas;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function loginForm(): View
    {
        return view('login');
    }

    public function login(Request $request, SupabaseService $supabase): RedirectResponse
    {
        $datos = $request->validate([
            'correo' => Reglas::correo(),
            'contrasena' => ['required', 'string'],
        ], Reglas::mensajes());

        try {
            $respuesta = $supabase->iniciarSesion($datos['correo'], $datos['contrasena']);
        } catch (ConnectionException) {
            Log::warning('No se pudo conectar con Supabase durante el inicio de sesión.');

            return back()->withInput($request->only('correo'))->withErrors([
                'login' => 'No se pudo conectar con el servicio de autenticación. Inténtalo nuevamente.',
            ]);
        }

        $sesionSupabase = $respuesta->json();

        if (!$respuesta->successful()) {
            $codigo = is_array($sesionSupabase) ? ($sesionSupabase['error_code'] ?? '') : '';

            $mensaje = match ($codigo) {
                'email_not_confirmed' => 'Esta cuenta todavía no está habilitada para iniciar sesión. Contacta al administrador.',
                default => 'Correo electrónico o contraseña incorrectos.',
            };

            return back()->withInput($request->only('correo'))->withErrors(['login' => $mensaje]);
        }

        if (!$this->sesionCompleta($sesionSupabase)) {
            Log::error('Supabase devolvió una respuesta de autenticación incompleta.');

            return back()->withInput($request->only('correo'))->withErrors([
                'login' => 'No se pudo completar el inicio de sesión. Inténtalo nuevamente.',
            ]);
        }

        $this->abrirSesion($request, $supabase, $sesionSupabase, $datos['correo']);

        return redirect()->intended(route('inicio'))->with('mensaje', 'Has iniciado sesión correctamente.');
    }

    public function registerForm(): View
    {
        return view('registro');
    }

    public function register(Request $request, SupabaseService $supabase): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => Reglas::nombre(),
            'correo' => Reglas::correo(),
            'telefono' => Reglas::telefono(),
            'contrasena' => ['required', 'string', 'min:6'],
            'confirmarContrasena' => ['required', 'same:contrasena'],
        ], Reglas::mensajes());

        try {
            $respuesta = $supabase->registrarUsuario(
                $datos['nombre'],
                $datos['correo'],
                $datos['contrasena'],
                $datos['telefono']
            );
        } catch (ConnectionException) {
            Log::warning('No se pudo conectar con Supabase durante el registro.');

            return back()->withInput($request->except(['contrasena', 'confirmarContrasena']))->withErrors([
                'registro' => 'No se pudo conectar con el servicio de autenticación. Inténtalo nuevamente.',
            ]);
        }

        if ($respuesta->successful()) {
            $sesionSupabase = $respuesta->json();

            // Sin confirmación por correo, Supabase devuelve la sesión en el propio registro.
            // Si no la devuelve, se intenta iniciar sesión directamente con las credenciales recién creadas.
            if (!$this->sesionCompleta($sesionSupabase)) {
                try {
                    $login = $supabase->iniciarSesion($datos['correo'], $datos['contrasena']);
                    $sesionSupabase = $login->successful() ? $login->json() : null;
                } catch (ConnectionException) {
                    $sesionSupabase = null;
                }
            }

            if ($this->sesionCompleta($sesionSupabase)) {
                $this->abrirSesion($request, $supabase, $sesionSupabase, $datos['correo']);
                $this->guardarTelefono($request, $supabase, $datos['telefono']);

                return redirect()->route('inicio')->with('mensaje', 'Cuenta creada correctamente. ¡Bienvenido a Eventify!');
            }

            Log::warning('Registro correcto pero sin sesión automática. Verifica que "Confirm email" esté desactivado en Supabase (Authentication > Sign In / Providers > Email).');

            return redirect()->route('login')->with('mensaje', 'Cuenta creada correctamente. Inicia sesión para continuar.');
        }

        $codigo = is_array($respuesta->json()) ? ($respuesta->json()['error_code'] ?? '') : '';

        $mensaje = match ($codigo) {
            'user_already_exists', 'email_exists' => 'Ya existe una cuenta con ese correo electrónico.',
            'weak_password' => 'La contraseña es demasiado débil. Usa al menos 6 caracteres.',
            default => 'No se pudo crear la cuenta. Verifica los datos e inténtalo nuevamente.',
        };

        return back()->withInput($request->except(['contrasena', 'confirmarContrasena']))->withErrors([
            'registro' => $mensaje,
        ]);
    }

    public function logout(Request $request, SupabaseService $supabase): RedirectResponse
    {
        try {
            $respuesta = $supabase->cerrarSesion($request->session()->get('access_token'));
            $cierreRemotoCorrecto = $respuesta->successful();
        } catch (ConnectionException) {
            $cierreRemotoCorrecto = false;
        }

        if (!$cierreRemotoCorrecto) {
            Log::warning('No se pudo invalidar la sesión en Supabase durante el cierre local.');
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirect = redirect()->route('login');

        return $cierreRemotoCorrecto
            ? $redirect->with('mensaje', 'Has cerrado sesión correctamente.')
            : $redirect->withErrors([
                'login' => 'Se cerró la sesión en este navegador, pero no se pudo confirmar su invalidación en Supabase.',
            ]);
    }

    /** Garantiza que el teléfono quede en public.usuarios aunque el trigger no copie los metadatos. */
    private function guardarTelefono(Request $request, SupabaseService $supabase, string $telefono): void
    {
        try {
            $respuesta = $supabase->actualizarTelefono(
                $request->session()->get('access_token'),
                $request->session()->get('usuario.id'),
                $telefono
            );

            if (!$respuesta->successful() || empty($respuesta->json())) {
                Log::warning('No se pudo guardar el teléfono en public.usuarios (revisa las políticas RLS de la tabla).');
            }
        } catch (ConnectionException) {
            Log::warning('No se pudo conectar con Supabase para guardar el teléfono del perfil.');
        }
    }

    private function sesionCompleta(mixed $sesionSupabase): bool
    {
        return is_array($sesionSupabase)
            && !empty($sesionSupabase['access_token'])
            && !empty($sesionSupabase['refresh_token'])
            && !empty($sesionSupabase['user']['id']);
    }

    /** Guarda la sesión de Supabase en la sesión de Laravel (login y registro comparten este código). */
    private function abrirSesion(Request $request, SupabaseService $supabase, array $sesionSupabase, string $correo): void
    {
        $request->session()->regenerate();
        $request->session()->put([
            'access_token' => $sesionSupabase['access_token'],
            'refresh_token' => $sesionSupabase['refresh_token'],
            'token_expires_at' => now()->addSeconds((int) ($sesionSupabase['expires_in'] ?? 3600))->timestamp,
            'usuario' => [
                'id' => $sesionSupabase['user']['id'],
                'email' => $sesionSupabase['user']['email'] ?? $correo,
                'nombre' => $sesionSupabase['user']['user_metadata']['nombre']
                    ?? $sesionSupabase['user']['user_metadata']['name']
                    ?? $sesionSupabase['user']['email']
                    ?? $correo,
            ],
        ]);

        $this->guardarRolParaInterfaz($request, $supabase);
    }

    /**
     * El rol se lee de public.usuarios con el token del usuario. Se guarda solo para
     * mostrar enlaces en la interfaz; la autorizacion real la hace el middleware 'rol'.
     */
    private function guardarRolParaInterfaz(Request $request, SupabaseService $supabase): void
    {
        try {
            $respuesta = $supabase->perfil($request->session()->get('usuario.id'), $request->session()->get('access_token'));
            $perfil = $respuesta->successful() ? ($respuesta->json()[0] ?? []) : [];

            $request->session()->put('rol_interfaz', SupabaseService::rolSimplificado($perfil['rol'] ?? null) ?? 'usuario');

            if (!empty($perfil['nombre'])) {
                $request->session()->put('usuario.nombre', $perfil['nombre']);
            }
        } catch (ConnectionException) {
            $request->session()->put('rol_interfaz', 'usuario');
        }
    }
}
