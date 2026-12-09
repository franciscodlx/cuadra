<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentChannel: string
{
    /** QR de CoDi en la pantalla grande: muchas personas pueden pagar el mismo QR. */
    case CodiQr = 'CODI_QR';
    /** Notificación de cobro al celular: un cobro por persona. */
    case CodiPush = 'CODI_PUSH';
    /** Liga de pago de Pey (tarjeta): para quien no tiene CoDi. Una liga por persona. */
    case PaymentLink = 'LINK';

    /** Cobro de una sola persona: se paga una vez y queda marcado (a diferencia del QR compartido). */
    public function isPersonal(): bool
    {
        return $this !== self::CodiQr;
    }
}
