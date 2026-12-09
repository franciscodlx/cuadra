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
        /** Referencia numérica, concepto y clave de rastreo tal como los trae el banco (ADR 0010). */
        public ?string $numRef = null,
        public ?string $concept = null,
        public ?string $trackingKey = null,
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
        ?string $numRef = null,
        ?string $concept = null,
        ?string $trackingKey = null,
    ): self {
        return new self($deliveryId, $eventType, true, $channel, $transactionId, $codiQrId, $amount, $paidAt, $externalMetadata, $numRef, $concept, $trackingKey);
    }

    public static function other(string $deliveryId, string $eventType): self
    {
        return new self($deliveryId, $eventType, false);
    }
}
