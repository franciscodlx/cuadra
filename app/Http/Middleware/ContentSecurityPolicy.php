<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Controllers\PageController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSP de las pantallas: solo scripts propios (Vite compilado), WebSocket solo a Reverb, imágenes propias
 * o data: (los QR se dibujan como data URL). Estilos en línea permitidos: la cuadrícula de cupos usa el
 * atributo style para sus columnas. Con Vite en caliente (public/hot) no se aplica: inyecta scripts en línea.
 */
final class ContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (is_file(public_path('hot'))) {
            return $response;
        }

        $response->headers->set('Content-Security-Policy', self::policy());
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        return $response;
    }

    public static function policy(): string
    {
        $connect = ["'self'"];
        $rt = PageController::realtime();
        if ($rt !== null) {
            $connect[] = sprintf('%s://%s:%d', $rt['scheme'] === 'https' ? 'wss' : 'ws', $rt['host'], $rt['port']);
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            'connect-src '.implode(' ', $connect),
            "font-src 'self'",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
