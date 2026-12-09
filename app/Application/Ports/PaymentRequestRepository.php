<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\PaymentChannel;
use App\Domain\PaymentRequest;

interface PaymentRequestRepository
{
    public function save(PaymentRequest $request): void;

    public function find(string $id): ?PaymentRequest;

    /** Cobro vigente del cupo por ese canal y monto: el QR de la mesa se reutiliza en vez de emitir otro. */
    public function findActiveForSlot(string $slotId, PaymentChannel $channel, int $amountCents, \DateTimeImmutable $now): ?PaymentRequest;

    public function findByCodiQrId(string $codiQrId): ?PaymentRequest;

    public function findByProviderTransactionId(string $transactionId): ?PaymentRequest;

    public function findByPaymentLinkId(string $paymentLinkId): ?PaymentRequest;

    /**
     * Cobros que vale la pena conciliar: sin pagar y que expiraron después de $since (el banco
     * puede avisar tarde o no avisar).
     *
     * @return list<PaymentRequest>
     */
    public function listReconcilable(\DateTimeImmutable $since): array;
}
