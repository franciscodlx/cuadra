<?php

declare(strict_types=1);

namespace App\Infrastructure\Events;

use App\Application\Ports\EventPublisher;
use App\Infrastructure\Persistence\Time;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;

/**
 * Guarda cada hecho en la bitácora (pool_events, con número de secuencia para ponerse al día)
 * y lo transmite. Si la transmisión falla, el hecho ya quedó guardado: las pantallas lo recuperan.
 */
final readonly class LaravelEventPublisher implements EventPublisher
{
    public function __construct(
        private ConnectionInterface $db,
        private Dispatcher $events,
        private LoggerInterface $logger,
    ) {}

    public function publish(array $events): void
    {
        foreach ($events as $event) {
            $payload = $event->payload();
            $sequence = (int) $this->db->table('pool_events')->insertGetId([
                'pool_id' => $event->poolId(),
                'type' => $event->type(),
                'payload' => json_encode($payload),
                'occurred_at' => Time::toDb($event->occurredAt()),
            ]);
            try {
                $this->events->dispatch(new PoolEventBroadcast(
                    $sequence, $event->poolId(), $event->type(), $payload, $event->occurredAt()->format(DATE_ATOM),
                ));
            } catch (\Throwable $e) {
                $this->logger->warning('No se pudo transmitir el evento', ['type' => $event->type(), 'error' => $e->getMessage()]);
            }
        }
    }
}
