<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Money;
use App\Domain\PaymentChannel;

/**
 * Lo que una persona pide pagar.
 * - Con $slotId: paga lo que falta de un cupo que ya existe (su parte de la cuenta, una factura, su apartado).
 * - Sin $slotId: abre un cupo nuevo según la bolsa: aportar al regalo ($amount), apartar lugares
 *   del taller ($units) o patrocinar comidas ($units).
 */
final readonly class PaymentIntent
{
    public function __construct(
        public PaymentChannel $channel,
        public ?string $slotId = null,
        public ?string $name = null,
        public ?Money $amount = null,
        public int $units = 1,
        public ?string $message = null,
        public ?string $phone = null,
    ) {}
}
