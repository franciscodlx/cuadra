<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Money;
use App\Domain\PaymentChannel;

final readonly class LedgerEntry
{
    public const string SOURCE_CHARGE = 'cobro';

    public const string SOURCE_REFERENCE = 'referencia';

    public const string SOURCE_MANUAL = 'a mano';

    public function __construct(
        public string $transactionId,
        /** null cuando el pago llegó sin cobro de Cuadra y se asignó (por referencia o a mano). */
        public ?string $paymentRequestId,
        public string $poolId,
        public string $slotId,
        public Money $amount,
        public PaymentChannel $channel,
        public \DateTimeImmutable $paidAt,
        /** cobro (casó con su cobro) · referencia (por su numRef) · a mano (lo asignó quien organiza). */
        public string $source = self::SOURCE_CHARGE,
    ) {}
}
