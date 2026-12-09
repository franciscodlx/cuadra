<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Pool;

/** Quien organiza ya devolvió (desde su banca) lo que sobraba de un cupo (ADR 0010). */
final readonly class SettleRefund
{
    public function __construct(private PoolCommand $command) {}

    public function execute(string $poolId, string $slotId): void
    {
        $this->command->run($poolId, function (Pool $pool, \DateTimeImmutable $now) use ($slotId): void {
            $pool->settleRefund($slotId, $now);
        });
    }
}
