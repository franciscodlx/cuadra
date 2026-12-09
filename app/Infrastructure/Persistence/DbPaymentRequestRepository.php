<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\PaymentRequestRepository;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\PaymentRequest;
use Illuminate\Database\ConnectionInterface;

final readonly class DbPaymentRequestRepository implements PaymentRequestRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function save(PaymentRequest $request): void
    {
        $this->db->table('payment_requests')->upsert([[
            'id' => $request->id,
            'pool_id' => $request->poolId,
            'slot_id' => $request->slotId,
            'channel' => $request->channel->value,
            'amount_cents' => $request->amount->cents,
            'num_ref' => $request->numRef,
            'codi_qr_id' => $request->codiQrId,
            'provider_transaction_id' => $request->providerTransactionId,
            'payment_link_id' => $request->paymentLinkId,
            'qr_string' => $request->qrString,
            'payment_url' => $request->paymentUrl,
            'phone_masked' => $request->phoneMasked,
            'paid' => $request->paid,
            'expires_at' => Time::toDb($request->expiresAt),
            'created_at' => Time::toDb($request->createdAt),
        ]], ['id'], ['paid']);
    }

    public function find(string $id): ?PaymentRequest
    {
        return $this->first('id', $id);
    }

    public function findActiveForSlot(string $slotId, PaymentChannel $channel, int $amountCents, \DateTimeImmutable $now): ?PaymentRequest
    {
        $row = $this->db->table('payment_requests')
            ->where('slot_id', $slotId)
            ->where('channel', $channel->value)
            ->where('amount_cents', $amountCents)
            ->where('paid', false)
            ->where('expires_at', '>', $now->getTimestamp() + 30) // margen para alcanzar a escanear
            ->orderByDesc('expires_at')
            ->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function findByCodiQrId(string $codiQrId): ?PaymentRequest
    {
        return $this->first('codi_qr_id', $codiQrId);
    }

    public function findByProviderTransactionId(string $transactionId): ?PaymentRequest
    {
        return $this->first('provider_transaction_id', $transactionId);
    }

    public function findByPaymentLinkId(string $paymentLinkId): ?PaymentRequest
    {
        return $this->first('payment_link_id', $paymentLinkId);
    }

    public function listReconcilable(\DateTimeImmutable $since): array
    {
        return array_values($this->db->table('payment_requests')
            ->where('expires_at', '>', $since->getTimestamp())
            // Un QR puede recibir más de un pago; los cobros personales, solo mientras no estén pagados.
            ->where(fn ($q) => $q->where('channel', PaymentChannel::CodiQr->value)->orWhere('paid', false))
            ->orderBy('created_at')
            ->get()
            ->map(fn (\stdClass $row): PaymentRequest => self::hydrate($row))
            ->all());
    }

    private function first(string $column, string $value): ?PaymentRequest
    {
        $row = $this->db->table('payment_requests')->where($column, $value)->first();

        return $row === null ? null : self::hydrate($row);
    }

    private static function hydrate(\stdClass $row): PaymentRequest
    {
        $nullable = fn (mixed $v): ?string => $v === null ? null : (string) $v;

        return new PaymentRequest(
            id: (string) $row->id,
            poolId: (string) $row->pool_id,
            slotId: (string) $row->slot_id,
            channel: PaymentChannel::from((string) $row->channel),
            amount: Money::cents((int) $row->amount_cents),
            numRef: (string) $row->num_ref,
            expiresAt: Time::required($row->expires_at),
            createdAt: Time::required($row->created_at),
            codiQrId: $nullable($row->codi_qr_id),
            qrString: $nullable($row->qr_string),
            providerTransactionId: $nullable($row->provider_transaction_id),
            paymentLinkId: $nullable($row->payment_link_id),
            paymentUrl: $nullable($row->payment_url),
            phoneMasked: $nullable($row->phone_masked),
            paid: (bool) $row->paid,
        );
    }
}
