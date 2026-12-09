<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Money;
use App\Domain\PaymentChannel;

final readonly class LedgerEntry
{
    public function __construct(
        public string $transactionId,
        public string $paymentRequestId,
        public string $poolId,
        public string $slotId,
        public Money $amount,
        public PaymentChannel $channel,
        public \DateTimeImmutable $paidAt,
    ) {}
}
