<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Money;
use App\Domain\PaymentChannel;

final readonly class ConfirmedPayment
{
    public function __construct(
        public string $transactionId,
        public Money $amount,
        public PaymentChannel $channel,
        public \DateTimeImmutable $paidAt,
    ) {}
}
