<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\StrayPayment;

/** Pagos sin dueño. La llave es el transactionId de Pey: el mismo pago se registra una sola vez. */
interface StrayPaymentRepository
{
    /** true si se registró; false si ese pago ya estaba. */
    public function recordOnce(StrayPayment $payment): bool;

    public function find(string $id): ?StrayPayment;

    public function save(StrayPayment $payment): void;

    /** @return list<StrayPayment> Pendientes, el más antiguo primero. */
    public function pending(int $limit): array;

    /** @return list<StrayPayment> Resueltos recientes, el más nuevo primero. */
    public function recentlyResolved(int $limit): array;

    /** @return list<StrayPayment> Los que se asignaron a cupos de esta bolsa. */
    public function assignedToPool(string $poolId): array;
}
