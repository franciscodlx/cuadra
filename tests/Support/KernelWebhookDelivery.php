<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\Pey\WebhookDelivery;

/** Entrega el webhook firmado al endpoint real, pasando por el kernel HTTP de la prueba. */
final class KernelWebhookDelivery implements WebhookDelivery
{
    public function deliver(string $body, array $headers): int
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return test()->call('POST', '/webhooks/pey', [], [], [], $server, $body)->getStatusCode();
    }
}
