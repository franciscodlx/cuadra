<?php

declare(strict_types=1);

namespace App\Domain\Events;

/** Un hecho ya ocurrido. Se publica a las pantallas solo después del commit. */
interface DomainEvent
{
    public function poolId(): string;

    /** Nombre estable del evento, p. ej. «SlotPaid». */
    public function type(): string;

    public function occurredAt(): \DateTimeImmutable;

    /** @return array<string, mixed> */
    public function payload(): array;
}
