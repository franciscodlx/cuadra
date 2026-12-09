<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\HandlePaymentNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint que Pey llama. Responde rápido y con códigos que guían sus reintentos:
 * 2xx = procesado (aunque sea duplicado o ignorado), 503 = aún no confirmado (reintenta),
 * 401 = firma inválida, 400 = contrato roto.
 */
final class PeyWebhookController
{
    public function __invoke(Request $request, HandlePaymentNotification $handle): JsonResponse
    {
        // Los avisos de Pey pesan menos de 2 KB: no verificamos firmas de cuerpos enormes.
        $length = (int) $request->headers->get('content-length', '0');
        if ($length > (int) config('cuadra.webhook_max_bytes') || strlen($request->getContent()) > (int) config('cuadra.webhook_max_bytes')) {
            return response()->json(['error' => 'Aviso demasiado grande'], 413);
        }
        $headers = [];
        foreach (['webhook-id', 'webhook-timestamp', 'webhook-signature'] as $name) {
            $headers[$name] = $request->headers->get($name);
        }
        $outcome = $handle->execute($request->getContent(), $headers);

        return response()->json(['outcome' => $outcome], $outcome === 'unconfirmed' ? 503 : 200);
    }
}
