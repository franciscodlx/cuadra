<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Errors\MalformedNotification;
use App\Application\Ports\Clock;
use App\Application\Ports\NotificationReader;
use App\Application\Ports\VerifiedNotification;
use App\Domain\Money;
use App\Domain\PaymentChannel;

/** Contrato de los eventos de pago CoDi (docs.pey.mx/docs/webhooks/codi/qr y /pn). */
final readonly class PeyNotificationReader implements NotificationReader
{
    private const array PAYMENT_TYPES = [
        'codi.qr.payment_received' => PaymentChannel::CodiQr,
        'codi.pn.payment_received' => PaymentChannel::CodiPush,
    ];

    private const string LINK_TYPE = 'payment_link.status_updated';

    public function __construct(private StandardWebhooks $signer, private Clock $clock) {}

    public function read(string $rawBody, array $headers): VerifiedNotification
    {
        $deliveryId = $this->signer->verify($rawBody, $headers, $this->clock->now());

        try {
            $json = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new MalformedNotification('el cuerpo no es JSON');
        }
        if (! is_array($json) || ! is_string($json['type'] ?? null)) {
            throw new MalformedNotification('falta el campo type');
        }
        $type = $json['type'];
        if ($type === self::LINK_TYPE) {
            return $this->readPaymentLink($deliveryId, $json);
        }
        $channel = self::PAYMENT_TYPES[$type] ?? null;
        if ($channel === null) {
            return VerifiedNotification::other($deliveryId, $type);
        }

        $transactionId = $json['transactionId'] ?? null;
        $amount = $json['amount'] ?? null;
        $datePaid = $json['datePaid'] ?? null;
        if (! is_string($transactionId) || $transactionId === '') {
            throw new MalformedNotification('transactionId requerido');
        }
        if (! is_int($amount) && ! is_float($amount) || $amount <= 0) {
            throw new MalformedNotification('amount debe ser un número positivo');
        }
        if (! is_int($datePaid) || $datePaid <= 0) {
            throw new MalformedNotification('datePaid debe ser un entero positivo');
        }
        $codiQrId = $json['codiQrId'] ?? null;
        $metadata = $json['metadata']['externalMetadata'] ?? [];

        return VerifiedNotification::payment(
            deliveryId: $deliveryId,
            eventType: $type,
            channel: $channel,
            transactionId: $transactionId,
            codiQrId: is_string($codiQrId) ? $codiQrId : null,
            amount: Money::fromPesos($amount),
            paidAt: (new \DateTimeImmutable)->setTimestamp($datePaid),
            externalMetadata: self::stringify(is_array($metadata) ? $metadata : []),
            numRef: is_string($json['numRef'] ?? null) || is_int($json['numRef'] ?? null) ? (string) $json['numRef'] : null,
            concept: is_string($json['concept'] ?? null) ? $json['concept'] : null,
            trackingKey: is_string($json['metadata']['trackingKey'] ?? null) ? $json['metadata']['trackingKey'] : null,
        );
    }

    /**
     * Liga de pago: solo PAID es un pago (PROCESSING y PARTIAL se ignoran). Una liga de un solo pago
     * trae una transacción; si trae varias, se toma la última y la confirmación con Pey decide
     * (las demás las encuentra la conciliación).
     *
     * @param  array<mixed>  $json
     */
    private function readPaymentLink(string $deliveryId, array $json): VerifiedNotification
    {
        if (($json['status'] ?? null) !== 'PAID') {
            return VerifiedNotification::other($deliveryId, self::LINK_TYPE);
        }
        $transactions = is_array($json['transactions'] ?? null) ? array_values($json['transactions']) : [];
        $tx = $transactions === [] ? null : $transactions[count($transactions) - 1];
        $transactionId = is_array($tx) ? ($tx['transactionId'] ?? null) : null;
        if (! is_array($tx) || ! is_string($transactionId) || $transactionId === '') {
            throw new MalformedNotification('la liga pagada no trae transactionId');
        }
        $amount = $tx['amountBreakdown']['base'] ?? $tx['amount'] ?? null;
        if (! is_int($amount) && ! is_float($amount) || $amount <= 0) {
            throw new MalformedNotification('amount debe ser un número positivo');
        }
        $metadata = self::stringify(is_array($tx['metadata'] ?? null) ? $tx['metadata'] : []);
        $reference = $json['clientReferenceId'] ?? null;
        if (is_string($reference) && $reference !== '') {
            // clientReferenceId es nuestro id del cobro: manda sobre lo que diga la metadata.
            $metadata['paymentRequestId'] = $reference;
        }

        return VerifiedNotification::payment(
            deliveryId: $deliveryId,
            eventType: self::LINK_TYPE,
            channel: PaymentChannel::PaymentLink,
            transactionId: $transactionId,
            codiQrId: null,
            amount: Money::fromPesos($amount),
            paidAt: $this->clock->now(),
            externalMetadata: $metadata,
        );
    }

    /**
     * @param  array<mixed>  $record
     * @return array<string, string>
     */
    public static function stringify(array $record): array
    {
        $out = [];
        foreach ($record as $key => $value) {
            if ($value === null) {
                continue;
            }
            $out[(string) $key] = is_string($value) ? $value : (string) json_encode($value);
        }

        return $out;
    }
}
