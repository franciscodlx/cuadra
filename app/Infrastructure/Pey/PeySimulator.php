<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Ports\Clock;
use App\Application\Ports\CodiCharge;
use App\Application\Ports\ConfirmedTransaction;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentLinkCharge;
use App\Domain\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Pey no tiene sandbox (ADR 0004). El simulador implementa el mismo puerto que la API real y,
 * al «pagar», firma el webhook con Standard Webhooks y lo entrega al endpoint real de la app:
 * verificación, deduplicación y cumplimiento recorren exactamente el camino de producción.
 * Su estado vive en tablas sim_* (PHP no comparte memoria entre peticiones).
 */
final readonly class PeySimulator implements PaymentGateway
{
    public function __construct(
        private ConnectionInterface $db,
        private StandardWebhooks $signer,
        private WebhookDelivery $delivery,
        private Clock $clock,
    ) {}

    public function createQr(CodiCharge $charge): array
    {
        $codiQrId = bin2hex(random_bytes(5));
        $this->issue($codiQrId, 'qr', $charge, null);

        // Misma forma que devuelve Pey; el «SIM» deja claro que no es cobrable.
        $qrString = (string) json_encode(['TYP' => 20, 'v' => ['DEV' => 'SIM'], 'ic' => ['IDC' => $codiQrId, 'DES' => $charge->concept]]);

        return ['codiQrId' => $codiQrId, 'qrString' => $qrString];
    }

    public function sendPushNotification(CodiCharge $charge, string $phone): array
    {
        $transactionId = (string) Str::ulid();
        $this->issue($transactionId, 'pn', $charge, $transactionId);

        return ['transactionId' => $transactionId, 'codiId' => (string) random_int(10 ** 9, 10 ** 10 - 1).random_int(10 ** 9, 10 ** 10 - 1)];
    }

    public function getTransaction(string $transactionId): ?ConfirmedTransaction
    {
        $row = $this->db->table('sim_transactions')->where('id', $transactionId)->first();

        return $row === null ? null : self::toConfirmed($row);
    }

    public function listQrTransactions(string $codiQrId): array
    {
        return array_values($this->db->table('sim_transactions')->where('ref', $codiQrId)->orderByDesc('paid_at')->get()
            ->map(fn (\stdClass $row): ConfirmedTransaction => self::toConfirmed($row))
            ->all());
    }

    /** Sin página de pago real: la «liga» regresa a la página de la bolsa y se paga con «Simular pago». */
    public function createPaymentLink(PaymentLinkCharge $charge): array
    {
        $paymentLinkId = (string) Str::ulid();
        $this->issue($paymentLinkId, 'link', new CodiCharge($charge->amount, 'Liga de pago', '0000000', 0, $charge->metadata), null);

        return ['paymentLinkId' => $paymentLinkId, 'url' => $charge->successUrl];
    }

    public function listPaymentLinkTransactions(string $paymentLinkId): array
    {
        return $this->listQrTransactions($paymentLinkId);
    }

    /**
     * Simula que alguien pagó desde su app bancaria (o con tarjeta en la liga de pago).
     *
     * @param  int  $deliveries  >1 demuestra la deduplicación; 0 simula un webhook perdido
     *                           (el pago existe en «Pey» y solo la conciliación lo encuentra).
     * @return array{transactionId: string, statuses: list<int>}
     */
    public function pay(string $ref, ?float $amountPesos = null, int $deliveries = 1): array
    {
        $issued = $this->db->table('sim_charges')->where('ref', $ref)->first();
        if ($issued === null) {
            throw new \InvalidArgumentException("El simulador no emitió ningún cobro con referencia {$ref}");
        }
        $amount = $amountPesos ?? ((int) $issued->amount_cents) / 100;
        $isQr = $issued->channel === 'qr';
        $isLink = $issued->channel === 'link';
        $transactionId = $isQr || $isLink ? (string) Str::ulid() : (string) $issued->transaction_id;
        if (! $isQr && $this->db->table('sim_transactions')->where('ref', $ref)->exists()) {
            throw new \InvalidArgumentException($isLink ? 'Esa liga de pago ya se pagó' : 'Esa notificación de cobro ya se pagó');
        }
        $now = $this->clock->now();
        /** @var array<string, string> $metadata */
        $metadata = json_decode((string) $issued->metadata, true) ?: [];

        $this->db->table('sim_transactions')->insert([
            'id' => $transactionId,
            'ref' => $ref,
            'amount_cents' => Money::fromPesos($amount)->cents,
            'metadata' => json_encode($metadata),
            'paid_at' => $now->getTimestamp(),
        ]);

        $body = $isLink
            ? self::linkPaidBody($ref, $transactionId, $amount, $metadata)
            : (string) json_encode(array_filter([
                'type' => $isQr ? 'codi.qr.payment_received' : 'codi.pn.payment_received',
                'amount' => $amount,
                'apiKeyId' => 'sim-api-key',
                'codiQrId' => $isQr ? $ref : null,
                'concept' => $issued->concept,
                'datePaid' => $now->getTimestamp(),
                'numRef' => $issued->num_ref,
                'transactionId' => $transactionId,
                'metadata' => [
                    'clabe' => '000000000000000000',
                    'bankCode' => 40012,
                    'accountType' => 40,
                    'description' => $issued->concept,
                    'trackingKey' => 'SIM'.random_int(1_000_000, 9_999_999),
                    'externalMetadata' => $metadata,
                ],
            ], fn (mixed $v): bool => $v !== null));

        $webhookId = 'msg_'.Str::uuid();
        $timestamp = $now->getTimestamp();
        $headers = [
            'content-type' => 'application/json',
            'webhook-id' => $webhookId,
            'webhook-timestamp' => (string) $timestamp,
            'webhook-signature' => $this->signer->sign($webhookId, $timestamp, $body),
        ];
        $statuses = [];
        for ($i = 0; $i < $deliveries; $i++) {
            $statuses[] = $this->delivery->deliver($body, $headers);
        }

        return ['transactionId' => $transactionId, 'statuses' => $statuses];
    }

    /**
     * Forma de payment_link.status_updated (docs.pey.mx/docs/webhooks/payment-link/status-update).
     *
     * @param  array<string, string>  $metadata
     */
    private static function linkPaidBody(string $paymentLinkId, string $transactionId, float $amount, array $metadata): string
    {
        return (string) json_encode([
            'apiKeyId' => 'sim-api-key',
            'type' => 'payment_link.status_updated',
            'paymentLinkId' => $paymentLinkId,
            'status' => 'PAID',
            'clientReferenceId' => $metadata['paymentRequestId'] ?? null,
            'remainingAmount' => 0,
            'transactions' => [[
                'transactionId' => $transactionId,
                'paymentMethod' => 'CARD',
                'amount' => $amount,
                'amountBreakdown' => ['base' => $amount, 'tip' => 0, 'fee' => 0],
                'applicationFee' => 0,
                'metadata' => $metadata,
            ]],
        ]);
    }

    /**
     * Un QR que Cuadra no emitió (uno viejo, impreso en la factura) y sin metadata: al pagarlo, el aviso
     * llega sin cobro que lo identifique. Así se ensaya la conciliación de pagos sin dueño (ADR 0010).
     */
    public function issueForeignQr(Money $amount, ?string $concept, ?string $numRef): string
    {
        $ref = 'old'.bin2hex(random_bytes(4));
        $this->issue($ref, 'qr', new CodiCharge($amount, $concept ?? 'Pago', $numRef ?? '0000000', 0, []), null);

        return $ref;
    }

    private function issue(string $ref, string $channel, CodiCharge $charge, ?string $transactionId): void
    {
        $this->db->table('sim_charges')->insert([
            'ref' => $ref,
            'channel' => $channel,
            'amount_cents' => $charge->amount->cents,
            'concept' => $charge->concept,
            'num_ref' => $charge->numRef,
            'metadata' => json_encode($charge->metadata),
            'transaction_id' => $transactionId,
            'created_at' => $this->clock->now()->getTimestamp(),
        ]);
    }

    private static function toConfirmed(\stdClass $row): ConfirmedTransaction
    {
        /** @var array<string, string> $metadata */
        $metadata = json_decode((string) $row->metadata, true) ?: [];

        return new ConfirmedTransaction(
            id: (string) $row->id,
            paid: true,
            amount: Money::cents((int) $row->amount_cents),
            paidAt: (new \DateTimeImmutable)->setTimestamp((int) $row->paid_at),
            externalMetadata: $metadata,
        );
    }
}
