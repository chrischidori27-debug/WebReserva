<?php

namespace App\Http\Middleware;

use App\Services\SupabaseService;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifica el rol consultando public.usuarios con el token del usuario (RLS).
 * Debe ejecutarse despues de supabase.auth. El rol nunca se toma del cliente.
 */
class EnsureUserHasRole
{
    public function __construct(private SupabaseService $supabase)
    {
    }

    public function handle(Request $request, Closure $next, string ...$rolesPermitidos): Response
    {
        $session = $request->session();

        try {
            $respuesta = $this->supabase->perfil($session->get('usuario.id'), $session->get('access_token'));
        } catch (ConnectionException) {
            Log::warning('No se pudo verificar el rol del usuario en Supabase.');
            abort(503, 'No se pudo verificar tus permisos. Inténtalo nuevamente.');
        }

        $perfil = $respuesta->successful() ? ($respuesta->json()[0] ?? null) : null;

        // cliente y organizador se tratan como un único rol: "usuario".
        $rol = SupabaseService::rolSimplificado($perfil['rol'] ?? null);

        if (!$perfil || !in_array($rol, $rolesPermitidos, true)) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $request->attributes->set('perfil', $perfil);

        return $next($request);
    }
}
