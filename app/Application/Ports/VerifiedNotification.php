<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Money;
use App\Domain\PaymentChannel;

/** Notificación del proveedor ya autenticada y traducida al lenguaje de la app. */
final readonly class VerifiedNotification
{
    /** @param array<string, string> $externalMetadata */
    private function __construct(
        public string $deliveryId,
        public string $eventType,
        public bool $isPayment,
        public ?PaymentChannel $channel = null,
        public ?string $transactionId = null,
        public ?string $codiQrId = null,
        public ?Money $amount = null,
        public ?\DateTimeImmutable $paidAt = null,
        public array $externalMetadata = [],
    ) {}

    /** @param array<string, string> $externalMetadata */
    public static function payment(
        string $deliveryId,
        string $eventType,
        PaymentChannel $channel,
        string $transactionId,
        ?string $codiQrId,
        Money $amount,
        \DateTimeImmutable $paidAt,
        array $externalMetadata,
    ): self {
        return new self($deliveryId, $eventType, true, $channel, $transactionId, $codiQrId, $amount, $paidAt, $externalMetadata);
    }

    public static function other(string $deliveryId, string $eventType): self
    {
        return new self($deliveryId, $eventType, false);
    }
}
