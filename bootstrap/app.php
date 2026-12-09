<?php

use App\Application\Errors\AgentFailed;
use App\Application\Errors\InvalidSignature;
use App\Application\Errors\MalformedNotification;
use App\Application\Errors\NotFound;
use App\Application\Errors\PaymentProviderError;
use App\Domain\DomainError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware([])->group(base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Detrás de cloudflared + Caddy (el contenedor solo escucha en 127.0.0.1): la IP real del
        // público viene en X-Forwarded-For. Sin esto el límite de cobros vería a todos como una sola IP.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'webhooks/*') || $request->expectsJson(),
        );
        // Errores esperados del negocio: no se reportan como fallas, se traducen a HTTP.
        $exceptions->dontReport([DomainError::class, NotFound::class, InvalidSignature::class, MalformedNotification::class]);
        $exceptions->render(fn (DomainError $e) => response()->json(['error' => $e->getMessage()], 422));
        $exceptions->render(fn (NotFound $e) => response()->json(['error' => $e->getMessage()], 404));
        $exceptions->render(fn (InvalidSignature $e) => response()->json(['error' => 'Firma inválida'], 401));
        $exceptions->render(fn (MalformedNotification $e) => response()->json(['error' => $e->getMessage()], 400));
        // Muse y su respaldo fallaron (o no hay respaldo): 503, la persona puede usar el formulario.
        $exceptions->render(fn (AgentFailed $e) => response()->json(
            ['error' => 'Muse no está disponible en este momento. Intenta de nuevo o usa el formulario.', 'type' => 'AGENT_UNAVAILABLE'],
            503,
            ['Retry-After' => '30'],
        ));
        // Nunca 502/504: detrás de Cloudflare se reemplazan por su página y se pierde el mensaje.
        // Rechazo de Pey (4xx) → 424: reintentar no sirve. Pey caído o lento → 503 con Retry-After.
        $exceptions->render(fn (PaymentProviderError $e) => match ($e->kind()) {
            PaymentProviderError::CODI_NOT_ENABLED => response()->json([
                'error' => 'CoDi todavía no está activado en la cuenta de Pey. En cuanto lo activen, los cobros funcionan.',
                'type' => 'CODI_NOT_ENABLED',
            ], 424),
            PaymentProviderError::PAYMENTS_NOT_ENABLED => response()->json([
                'error' => 'Esta bolsa todavía no puede recibir pagos: la cuenta de Pey aún no tiene activado el cobro con tarjeta ni con CoDi. No se cobró nada.',
                'type' => 'PAYMENTS_NOT_ENABLED',
            ], 424),
            PaymentProviderError::REJECTED => response()->json(['error' => 'El banco rechazó el cobro. Avísale al operador.', 'type' => 'PROVIDER_REJECTED'], 424),
            default => response()->json(['error' => 'El banco no respondió, intenta de nuevo en un momento.', 'type' => 'PROVIDER_UNAVAILABLE'], 503, ['Retry-After' => '30']),
        });
    })->create();
