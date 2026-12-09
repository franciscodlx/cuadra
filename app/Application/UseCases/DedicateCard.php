<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Pool;

/** 17. Quien organiza confirma (y puede editar) la dedicatoria de la tarjeta colectiva. */
final readonly class DedicateCard
{
    public function __construct(private PoolCommand $command) {}

    public function execute(string $poolId, string $text): string
    {
        return $this->command->run($poolId, function (Pool $pool, \DateTimeImmutable $now) use ($text): string {
            $pool->dedicate($text, $now);

            return (string) $pool->dedication();
        });
    }
}
