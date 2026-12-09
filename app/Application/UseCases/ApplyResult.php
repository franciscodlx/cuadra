<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Events\DomainEvent;

final readonly class ApplyResult
{
    /**
     * @param  'applied'|'duplicate'|'unmatched'  $outcome
     * @param  list<DomainEvent>  $events
     */
    public function __construct(public string $outcome, public array $events = []) {}
}
