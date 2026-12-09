<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

/** Cómo el simulador entrega un webhook firmado a la app (HTTP real o, en pruebas, el kernel). */
interface WebhookDelivery
{
    /**
     * @param  array<string, string>  $headers
     * @return int Código HTTP de la respuesta.
     */
    public function deliver(string $body, array $headers): int;
}
