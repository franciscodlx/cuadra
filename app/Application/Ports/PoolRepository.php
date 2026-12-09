<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Pool;

/** Carga y guarda la bolsa completa (con sus cupos): es la unidad de consistencia. */
interface PoolRepository
{
    public function find(string $id): ?Pool;

    public function save(Pool $pool): void;

    /** @return list<string> Bolsas de taller con apartados vigentes o vencidos sin liberar. */
    public function idsWithHoldsDueBy(\DateTimeImmutable $now): array;

    /** @return list<array{id: string, kind: string, title: string, status: string, createdAt: string}> */
    public function recent(int $limit): array;
}
