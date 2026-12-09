<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas del operador: Bearer ADMIN_TOKEN, comparado en tiempo constante. Los intentos fallidos
 * por IP se limitan (ADR 0019): adivinar el token a fuerza de intentos no es viable.
 */
final class RequireAdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = 'admin-failures:'.$request->ip();
        $maxFailures = max(1, (int) config('cuadra.admin_failures_per_minute'));
        if (RateLimiter::tooManyAttempts($key, $maxFailures)) {
            return response()->json(
                ['error' => 'Demasiados intentos con un token inválido. Espera un minuto.'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) RateLimiter::availableIn($key)],
            );
        }

        $expected = (string) config('cuadra.admin_token');
        $given = (string) $request->bearerToken();
        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            RateLimiter::hit($key, 60);

            return response()->json(['error' => 'Se requiere el token de operador'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
