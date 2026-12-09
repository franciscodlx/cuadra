<?php

declare(strict_types=1);

namespace App\Application\Ports;

/**
 * ¿Se puede cobrar con CoDi (QR o aviso al celular) ahora mismo? Mientras Pey no active CoDi en la cuenta,
 * los cobros van por la liga de pago con tarjeta (ADR 0012).
 */
interface CodiAvailability
{
    public function available(): bool;
}
