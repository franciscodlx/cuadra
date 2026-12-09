<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Errors\InvalidSignature;

/**
 * Standard Webhooks (https://www.standardwebhooks.com), el esquema que usa Pey:
 *   firma = "v1," + base64(HMAC-SHA256(clave, "{webhook-id}.{webhook-timestamp}.{cuerpo}"))
 * La clave es el base64 que sigue a "whsec_". Se verifica SIEMPRE sobre el cuerpo crudo.
 */
final readonly class StandardWebhooks
{
    /** Tolerancia de reloj del estándar: 5 minutos. */
    public const int DEFAULT_TOLERANCE_SECONDS = 300;

    private string $key;

    public function __construct(
        #[\SensitiveParameter] string $secret,
        private int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
    ) {
        $encoded = str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret;
        $key = base64_decode($encoded, true);
        if ($key === false || $key === '') {
            throw new \InvalidArgumentException('Secreto de webhook vacío o mal formado');
        }
        $this->key = $key;
    }

    public function sign(string $id, int $timestamp, string $body): string
    {
        return 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $this->key, true));
    }

    /**
     * Devuelve el webhook-id autenticado o lanza InvalidSignature.
     *
     * @param  array<string, string|null>  $headers  En minúsculas.
     */
    public function verify(string $body, array $headers, \DateTimeImmutable $now): string
    {
        $id = $headers['webhook-id'] ?? null;
        $timestamp = $headers['webhook-timestamp'] ?? null;
        $signatures = $headers['webhook-signature'] ?? null;
        if ($id === null || $id === '' || $timestamp === null || $signatures === null || $signatures === '') {
            throw new InvalidSignature('faltan encabezados webhook-*');
        }
        if (preg_match('/^\d+$/', $timestamp) !== 1) {
            throw new InvalidSignature('webhook-timestamp no es un entero');
        }
        $ts = (int) $timestamp;
        if (abs($now->getTimestamp() - $ts) > $this->toleranceSeconds) {
            throw new InvalidSignature('mensaje fuera de la ventana de tiempo');
        }

        $expected = substr($this->sign($id, $ts, $body), 3);
        // El encabezado puede traer varias firmas separadas por espacio (rotación de secretos).
        foreach (explode(' ', $signatures) as $candidate) {
            [$version, $value] = array_pad(explode(',', $candidate, 2), 2, '');
            if ($version === 'v1' && $value !== '' && hash_equals($expected, $value)) {
                return $id;
            }
        }
        throw new InvalidSignature('ninguna firma coincide');
    }
}
