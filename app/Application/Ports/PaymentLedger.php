<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Libro de cargos aplicados. Su llave es el transactionId de Pey: un cargo cuenta una sola vez. */
interface PaymentLedger
{
    /** true si se registró; false si ese cargo ya estaba aplicado. */
    public function recordOnce(LedgerEntry $entry): bool;

    /** @return list<LedgerEntry> Cargos de la bolsa en el orden en que se registraron. */
    public function listForPool(string $poolId): array;
}
