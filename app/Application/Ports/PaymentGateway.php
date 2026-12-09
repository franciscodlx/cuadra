<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface PaymentGateway
{
    /** @return array{codiQrId: string, qrString: string} */
    public function createQr(CodiCharge $charge): array;

    /** @return array{transactionId: string, codiId: string} */
    public function sendPushNotification(CodiCharge $charge, string $phone): array;

    public function getTransaction(string $transactionId): ?ConfirmedTransaction;

    /** @return list<ConfirmedTransaction> Pagos más recientes de un QR. */
    public function listQrTransactions(string $codiQrId): array;

    /**
     * Liga de pago (tarjeta) para quien no tiene CoDi. Pey no la hace expirar.
     *
     * @return array{paymentLinkId: string, url: string}
     */
    public function createPaymentLink(PaymentLinkCharge $charge): array;

    /** @return list<ConfirmedTransaction> Transacciones de una liga, ya confirmadas una por una. */
    public function listPaymentLinkTransactions(string $paymentLinkId): array;
}
