<?php

namespace App\Http\Middleware;

use App\Services\SupabaseService;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureSupabaseAuthenticated
{
    public function __construct(private SupabaseService $supabase)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $refreshToken = $session->get('refresh_token');

        if (!$session->has('access_token') || !$refreshToken || !$session->has('usuario.id')) {
            return redirect()->route('login')->withErrors([
                'login' => 'Inicia sesión para continuar.',
            ]);
        }

        if ($session->get('token_expires_at', 0) <= now()->addSeconds(30)->timestamp) {
            try {
                $respuesta = $this->supabase->renovarSesion($refreshToken);
            } catch (ConnectionException $exception) {
                Log::warning('No se pudo conectar con Supabase para renovar la sesión.');

                abort(503, 'No se pudo verificar tu sesión. Inténtalo nuevamente.');
            }

            $sesionSupabase = $respuesta->json();

            if (
                !$respuesta->successful()
                || !is_array($sesionSupabase)
                || empty($sesionSupabase['access_token'])
                || empty($sesionSupabase['refresh_token'])
            ) {
                $session->invalidate();
                $session->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'login' => 'Tu sesión expiró. Inicia sesión nuevamente.',
                ]);
            }

            $session->put([
                'access_token' => $sesionSupabase['access_token'],
                'refresh_token' => $sesionSupabase['refresh_token'],
                'token_expires_at' => now()->addSeconds((int) ($sesionSupabase['expires_in'] ?? 3600))->timestamp,
            ]);
        }

        return $next($request);
    }
}
