<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\IdGenerator;
use App\Domain\Money;
use App\Domain\Pool;
use App\Domain\Slot;

/** 19. Agrega una factura a una cobranza abierta; recibe su propia referencia. */
final readonly class AddInvoice
{
    public function __construct(private PoolCommand $command, private IdGenerator $ids) {}

    public function execute(string $poolId, string $folio, ?string $customer, Money $amount): Slot
    {
        return $this->command->run($poolId, fn (Pool $pool, \DateTimeImmutable $now): Slot => $pool->addInvoice(
            $this->ids->newId(), $folio, $customer, $amount, $this->ids->numericRef(), $now,
        ));
    }
}
