<?php

declare(strict_types=1);

namespace App\Domain;

enum StrayStatus: string
{
    /** Llegó dinero confirmado que no casa con ningún cobro: espera a quien organiza. */
    case Pending = 'pending';
    /** Se aplicó a un cupo (por su referencia o porque quien organiza lo eligió). */
    case Assigned = 'assigned';
    /** No es de ninguna bolsa: quien organiza lo devolvió o lo maneja fuera de Cuadra. */
    case Dismissed = 'dismissed';
}
