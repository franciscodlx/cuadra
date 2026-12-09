<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

/**
 * Entrega el webhook pasando por el kernel HTTP en el mismo proceso (sin red).
 * Para la demo de consola: mismo endpoint, misma firma, misma deduplicación.
 */
final readonly class InProcessWebhookDelivery implements WebhookDelivery
{
    public function __construct(private Kernel $kernel) {}

    public function deliver(string $body, array $headers): int
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $request = Request::create('/webhooks/pey', 'POST', server: $server, content: $body);
        $response = $this->kernel->handle($request);
        $this->kernel->terminate($request, $response);

        return $response->getStatusCode();
    }
}
