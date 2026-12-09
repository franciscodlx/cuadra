<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\UnitOfWork;
use Illuminate\Database\ConnectionInterface;

/** Transacción de base de datos. En SQLite es BEGIN IMMEDIATE: los escritores se forman en fila. */
final readonly class DbUnitOfWork implements UnitOfWork
{
    public function __construct(private ConnectionInterface $db) {}

    public function run(callable $work): mixed
    {
        return $this->db->transaction(fn () => $work(), attempts: 3);
    }
}
