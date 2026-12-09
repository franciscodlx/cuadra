<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\PoolRepository;
use App\Application\Ports\UnitOfWork;
use App\Domain\DomainError;
use App\Domain\Pool;
use App\Domain\PoolKind;

/** Abre una bolsa de cualquiera de los cinco casos. */
final readonly class OpenPool
{
    public function __construct(
        private PoolRepository $pools,
        private IdGenerator $ids,
        private Clock $clock,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private int $defaultHoldMinutes = 10,
    ) {}

    public function execute(OpenPoolCommand $c): Pool
    {
        $now = $this->clock->now();
        $id = $this->ids->newId();
        $pool = match ($c->kind) {
            PoolKind::Split => Pool::split(
                $id, $c->title, $c->description,
                $c->total ?? throw new DomainError('Falta el total de la cuenta'),
                array_map(fn (array $p): array => [
                    'id' => $this->ids->newId(),
                    'name' => $p['name'],
                    'reference' => $this->ids->numericRef(),
                    'amount' => $p['amount'] ?? null,
                ], $c->people),
                $now,
            ),
            PoolKind::Gift => Pool::gift($id, $c->title, $c->description, $c->goal ?? throw new DomainError('Falta la meta del regalo'), $now),
            PoolKind::Workshop => Pool::workshop(
                $id, $c->title, $c->description,
                $c->seats ?? throw new DomainError('Faltan los lugares del taller'),
                $c->unitPrice ?? throw new DomainError('Falta el precio por lugar'),
                ($c->holdMinutes ?? $this->defaultHoldMinutes) * 60,
                $now,
            ),
            PoolKind::Invoices => Pool::invoices(
                $id, $c->title, $c->description,
                array_map(fn (array $i): array => [
                    'id' => $this->ids->newId(),
                    'folio' => $i['folio'],
                    'customer' => $i['customer'],
                    'amount' => $i['amount'],
                    'reference' => $this->ids->numericRef(),
                ], $c->invoices),
                $now,
            ),
            PoolKind::Meals => Pool::meals($id, $c->title, $c->description, $c->unitPrice ?? throw new DomainError('Falta el precio por comida'), $now),
        };

        $this->uow->run(fn () => $this->pools->save($pool));
        $this->afterCommit->dispatch($pool->releaseEvents());

        return $pool;
    }
}
