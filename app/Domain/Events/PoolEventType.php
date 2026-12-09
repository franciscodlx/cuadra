<?php

declare(strict_types=1);

namespace App\Domain\Events;

/** Catálogo de hechos de una bolsa. El nombre viaja tal cual a las pantallas. */
enum PoolEventType: string
{
    case PoolOpened = 'PoolOpened';
    /** Alguien apartó un lugar, aportó, patrocinó o pidió pagar su parte. */
    case SlotOpened = 'SlotOpened';
    /** Llegó dinero confirmado a un cupo (puede ser parcial). */
    case PaymentReceived = 'PaymentReceived';
    /** El cupo quedó cubierto. */
    case SlotPaid = 'SlotPaid';
    /** Un apartado venció sin pago y su lugar se liberó. */
    case HoldExpired = 'HoldExpired';
    /** Llegó un pago sin lugar disponible: el operador debe devolverlo. */
    case RefundNeeded = 'RefundNeeded';
    /** Pagaron de más: el excedente queda señalado. */
    case Overpaid = 'Overpaid';
    /** Todos pagaron, la meta se alcanzó o el cupo se llenó. */
    case PoolCompleted = 'PoolCompleted';
    case PoolClosed = 'PoolClosed';
    /** El mostrador sirvió una comida patrocinada. */
    case MealServed = 'MealServed';
    /** Quien organiza confirmó la dedicatoria de la tarjeta colectiva del regalo. */
    case CardDedicated = 'CardDedicated';
    case RefundSettled = 'RefundSettled';
}
