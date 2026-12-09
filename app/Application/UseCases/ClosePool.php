<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Pool;

final readonly class ClosePool
{
    public function __construct(private PoolCommand $command) {}

    public function execute(string $poolId): void
    {
        $this->command->run($poolId, fn (Pool $pool, \DateTimeImmutable $now) => $pool->close($now));
    }
}
