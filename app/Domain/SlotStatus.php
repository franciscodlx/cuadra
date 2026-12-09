<?php

declare(strict_types=1);

namespace App\Domain;

enum SlotStatus: string
{
    /** Esperando su pago. */
    case Pending = 'pending';
    /** Lugar apartado por unos minutos mientras la persona paga (taller). */
    case Held = 'held';
    /** Llegó un pago menor a lo que se debe: se acumula hasta completar. */
    case Partial = 'partial';
    /** Pagado y confirmado por el servidor. */
    case Paid = 'paid';
    /** El apartado venció sin pago: el lugar volvió a estar disponible. */
    case Expired = 'expired';
    /** Pagó cuando ya no había lugar (su apartado venció y otra persona lo tomó): hay que devolverle. */
    case Overflow = 'overflow';

    /** Cuenta para el cupo: lugar pagado o apartado vigente. */
    public function occupies(): bool
    {
        return $this === self::Paid || $this === self::Held || $this === self::Partial;
    }

    public function acceptsPayment(): bool
    {
        return $this !== self::Paid && $this !== self::Overflow;
    }
}
