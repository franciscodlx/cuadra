<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Events\DomainEvent;

interface EventPublisher
{
    /** @param list<DomainEvent> $events */
    public function publish(array $events): void;
}
