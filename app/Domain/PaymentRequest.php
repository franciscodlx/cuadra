<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Un cobro emitido para un cupo: QR de CoDi, notificación al celular o liga de pago (tarjeta).
 * Emitir un cobro NO confirma nada: el cupo se confirma solo cuando el pago llega confirmado.
 */
final readonly class PaymentRequest
{
    public function __construct(
        public string $id,
        public string $poolId,
        public string $slotId,
        public PaymentChannel $channel,
        public Money $amount,
        public string $numRef,
        public \DateTimeImmutable $expiresAt,
        public \DateTimeImmutable $createdAt,
        public ?string $codiQrId = null,
        public ?string $qrString = null,
        public ?string $providerTransactionId = null,
        public ?string $paymentLinkId = null,
        public ?string $paymentUrl = null,
        public ?string $phoneMasked = null,
        public bool $paid = false,
    ) {
        if ($amount->isZero()) {
            throw new DomainError('No se emite un cobro de $0');
        }
    }

    public function markPaid(): self
    {
        return new self(
            $this->id, $this->poolId, $this->slotId, $this->channel, $this->amount, $this->numRef,
            $this->expiresAt, $this->createdAt, $this->codiQrId, $this->qrString, $this->providerTransactionId,
            $this->paymentLinkId, $this->paymentUrl, $this->phoneMasked, true,
        );
    }

    public function isActiveAt(\DateTimeImmutable $now): bool
    {
        return ! $this->paid && $this->expiresAt > $now;
    }
}
