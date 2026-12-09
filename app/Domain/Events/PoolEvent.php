<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Hecho de una bolsa. Un solo tipo con un catálogo cerrado (PoolEventType) en lugar de una clase
 * por hecho: todos se publican igual (bitácora + tiempo real) y solo cambia su contenido.
 */
final readonly class PoolEvent implements DomainEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public PoolEventType $kind,
        private string $poolId,
        private array $payload,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function poolId(): string
    {
        return $this->poolId;
    }

    public function type(): string
    {
        return $this->kind->value;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
