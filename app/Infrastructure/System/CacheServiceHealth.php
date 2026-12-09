<?php

declare(strict_types=1);

namespace App\Infrastructure\System;

use App\Application\Ports\Clock;
use App\Application\Ports\ServiceHealth;
use Illuminate\Contracts\Cache\Repository as Cache;

/** Guarda el último estado de cada servicio en la caché compartida (base de datos en producción). */
final readonly class CacheServiceHealth implements ServiceHealth
{
    public function __construct(private Cache $cache, private Clock $clock) {}

    public function ok(string $service): void
    {
        $this->put($service, ['ok' => true, 'kind' => null, 'message' => null]);
    }

    public function failed(string $service, string $kind, string $message): void
    {
        $this->put($service, ['ok' => false, 'kind' => $kind, 'message' => mb_substr($message, 0, 200)]);
    }

    public function last(string $service): ?array
    {
        $value = $this->cache->get("cuadra:health:{$service}");
        if (! is_array($value) || ! is_bool($value['ok'] ?? null) || ! is_string($value['at'] ?? null)) {
            return null;
        }

        return [
            'ok' => $value['ok'],
            'kind' => is_string($value['kind'] ?? null) ? $value['kind'] : null,
            'message' => is_string($value['message'] ?? null) ? $value['message'] : null,
            'at' => $value['at'],
        ];
    }

    /** @param array{ok: bool, kind: ?string, message: ?string} $state */
    private function put(string $service, array $state): void
    {
        $this->cache->put("cuadra:health:{$service}", [...$state, 'at' => $this->clock->now()->format(DATE_ATOM)], 86400);
    }
}
