<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

/** Entrega por HTTP al endpoint real de la app, igual que lo haría Pey. */
final readonly class HttpWebhookDelivery implements WebhookDelivery
{
    public function __construct(private Http $http, private string $webhookUrl) {}

    public function deliver(string $body, array $headers): int
    {
        try {
            return $this->http
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->connectTimeout(3)
                ->timeout(15)
                ->post($this->webhookUrl)
                ->status();
        } catch (ConnectionException) {
            return 0;
        }
    }
}
