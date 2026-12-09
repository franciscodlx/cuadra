<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Reconciliation\SlotCandidate;

/** Vista de lectura: los cupos que todavía esperan dinero, en todas las bolsas abiertas. */
interface SlotDirectory
{
    /** @return list<SlotCandidate> */
    public function openCandidates(int $limit): array;

    /** @return list<SlotCandidate> Cupos abiertos con esta referencia de 7 dígitos (normalmente 0 o 1). */
    public function openWithReference(string $reference): array;
}
