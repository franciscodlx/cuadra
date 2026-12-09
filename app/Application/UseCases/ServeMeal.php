<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Pool;

/**
 * 20. El mostrador sirve una comida patrocinada: la acción que se puede comprobar.
 * Solo existe si alguien ya pagó esa comida; dos cajeros al mismo tiempo no sirven la misma.
 */
final readonly class ServeMeal
{
    public function __construct(private PoolCommand $command) {}

    /** @return array{sponsor: string, message: ?string, mealsAvailable: int} */
    public function execute(string $poolId): array
    {
        return $this->command->run($poolId, function (Pool $pool, \DateTimeImmutable $now): array {
            $slot = $pool->serveMeal($now);

            return ['sponsor' => $slot->label, 'message' => $slot->note, 'mealsAvailable' => $pool->mealsAvailable()];
        });
    }
}
