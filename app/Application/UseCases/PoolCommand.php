<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\Clock;
use App\Application\Ports\PoolRepository;
use App\Application\Ports\UnitOfWork;
use App\Domain\Pool;

/**
 * Molde de los comandos sobre una bolsa: cargar, cambiar, guardar en una transacción y publicar
 * los hechos después del commit. Lo usan cerrar, servir comida, agregar factura y liberar apartados.
 */
final readonly class PoolCommand
{
    public function __construct(
        private PoolRepository $pools,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private Clock $clock,
    ) {}

    /**
     * @template T
     *
     * @param  \Closure(Pool, \DateTimeImmutable): T  $change
     * @return T
     */
    public function run(string $poolId, \Closure $change): mixed
    {
        /** @var array{0: Pool, 1: T} $done */
        $done = $this->uow->run(function () use ($poolId, $change): array {
            $pool = $this->pools->find($poolId) ?? throw NotFound::of('la bolsa', $poolId);
            $result = $change($pool, $this->clock->now());
            $this->pools->save($pool);

            return [$pool, $result];
        });
        $this->afterCommit->dispatch($done[0]->releaseEvents());

        return $done[1];
    }
}
