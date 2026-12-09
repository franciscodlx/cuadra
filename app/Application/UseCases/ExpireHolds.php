<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\Clock;
use App\Application\Ports\PoolRepository;
use App\Domain\Pool;

/** Corre cada pocos segundos: suelta los lugares apartados que no se pagaron a tiempo. */
final readonly class ExpireHolds
{
    public function __construct(private PoolRepository $pools, private PoolCommand $command, private Clock $clock) {}

    /** @return int Apartados liberados. */
    public function execute(): int
    {
        $released = 0;
        foreach ($this->pools->idsWithHoldsDueBy($this->clock->now()) as $poolId) {
            $released += $this->command->run($poolId, fn (Pool $pool, \DateTimeImmutable $now): int => $pool->expireHolds($now));
        }

        return $released;
    }
}
