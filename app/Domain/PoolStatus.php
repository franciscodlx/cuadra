<?php

declare(strict_types=1);

namespace App\Domain;

enum PoolStatus: string
{
    /** Acepta cupos nuevos y pagos. */
    case Open = 'open';
    /** Se cumplió: todos pagaron, la meta se alcanzó o se llenaron los lugares. Los pagos que lleguen se siguen registrando. */
    case Completed = 'completed';
    /** El organizador la cerró: no acepta cupos nuevos (los pagos ya hechos se siguen registrando: el dinero es real). */
    case Closed = 'closed';
}
