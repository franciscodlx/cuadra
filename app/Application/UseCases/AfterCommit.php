<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\EventPublisher;
use App\Domain\Events\DomainEvent;

/**
 * Lo que pasa después de cada commit: publicar los hechos a las pantallas.
 * Nunca se llama dentro de una transacción: si el commit falla, nada sale.
 */
final readonly class AfterCommit
{
    public function __construct(private EventPublisher $publisher) {}

    /** @param list<DomainEvent> $events */
    public function dispatch(array $events): void
    {
        if ($events !== []) {
            $this->publisher->publish($events);
        }
    }
}
