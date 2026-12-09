<?php

declare(strict_types=1);

namespace App\Infrastructure\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Lleva un hecho del dominio a las pantallas por el canal público de la bolsa. */
final class PoolEventBroadcast implements ShouldBroadcastNow
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public readonly int $sequence,
        public readonly string $poolId,
        public readonly string $type,
        public readonly array $payload,
        public readonly string $occurredAt,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel("bolsa.{$this->poolId}");
    }

    public function broadcastAs(): string
    {
        return $this->type;
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['sequence' => $this->sequence, 'type' => $this->type, 'payload' => $this->payload, 'occurredAt' => $this->occurredAt];
    }
}
