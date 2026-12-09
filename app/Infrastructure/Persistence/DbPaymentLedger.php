<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PaymentLedger;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use Illuminate\Database\ConnectionInterface;

final readonly class DbPaymentLedger implements PaymentLedger
{
    public function __construct(private ConnectionInterface $db, private Clock $clock) {}

    public function recordOnce(LedgerEntry $entry): bool
    {
        // INSERT OR IGNORE sobre la llave primaria: la base decide, no una lectura previa.
        $inserted = $this->db->table('charges')->insertOrIgnore([
            'transaction_id' => $entry->transactionId,
            'payment_request_id' => $entry->paymentRequestId,
            'pool_id' => $entry->poolId,
            'slot_id' => $entry->slotId,
            'amount_cents' => $entry->amount->cents,
            'channel' => $entry->channel->value,
            'paid_at' => Time::toDb($entry->paidAt),
            'recorded_at' => Time::toDb($this->clock->now()),
            'source' => $entry->source,
        ]);

        return $inserted === 1;
    }

    public function listForPool(string $poolId): array
    {
        return array_values($this->db->table('charges')
            ->where('pool_id', $poolId)
            ->orderBy('recorded_at')->orderBy('transaction_id')
            ->get()
            ->map(fn (\stdClass $row): LedgerEntry => new LedgerEntry(
                transactionId: (string) $row->transaction_id,
                paymentRequestId: $row->payment_request_id === null ? null : (string) $row->payment_request_id,
                poolId: (string) $row->pool_id,
                slotId: (string) $row->slot_id,
                amount: Money::cents((int) $row->amount_cents),
                channel: PaymentChannel::from((string) $row->channel),
                paidAt: Time::required($row->paid_at),
                source: (string) $row->source,
            ))->all());
    }
}
