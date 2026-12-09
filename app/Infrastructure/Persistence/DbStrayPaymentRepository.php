<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\StrayPaymentRepository;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\StrayPayment;
use App\Domain\StrayStatus;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

final readonly class DbStrayPaymentRepository implements StrayPaymentRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function recordOnce(StrayPayment $payment): bool
    {
        return $this->db->table('stray_payments')->insertOrIgnore(self::row($payment)) === 1;
    }

    public function find(string $id): ?StrayPayment
    {
        $row = $this->db->table('stray_payments')->where('id', $id)->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function save(StrayPayment $payment): void
    {
        $this->db->table('stray_payments')->upsert([self::row($payment)], ['id'], ['status', 'pool_id', 'slot_id', 'resolution', 'resolved_at']);
    }

    public function pending(int $limit): array
    {
        return $this->list(fn ($q) => $q->where('status', StrayStatus::Pending->value)->orderBy('received_at')->orderBy('id'), $limit);
    }

    public function recentlyResolved(int $limit): array
    {
        return $this->list(fn ($q) => $q->where('status', '!=', StrayStatus::Pending->value)->orderByDesc('resolved_at')->orderBy('id'), $limit);
    }

    public function assignedToPool(string $poolId): array
    {
        return $this->list(fn ($q) => $q->where('status', StrayStatus::Assigned->value)->where('pool_id', $poolId)->orderBy('resolved_at'), 500);
    }

    /**
     * @param  \Closure(Builder): Builder  $query
     * @return list<StrayPayment>
     */
    private function list(\Closure $query, int $limit): array
    {
        return array_values($query($this->db->table('stray_payments'))->limit($limit)->get()
            ->map(fn (\stdClass $row): StrayPayment => self::hydrate($row))->all());
    }

    /** @return array<string, mixed> */
    private static function row(StrayPayment $p): array
    {
        return [
            'id' => $p->id,
            'amount_cents' => $p->amount->cents,
            'channel' => $p->channel->value,
            'paid_at' => Time::toDb($p->paidAt),
            'num_ref' => $p->numRef,
            'concept' => $p->concept,
            'tracking_key' => $p->trackingKey === null ? null : mb_substr($p->trackingKey, 0, 64),
            'reason' => mb_substr($p->reason, 0, 140),
            'status' => $p->status()->value,
            'pool_id' => $p->poolId(),
            'slot_id' => $p->slotId(),
            'resolution' => $p->resolution(),
            'received_at' => Time::toDb($p->receivedAt),
            'resolved_at' => Time::toDb($p->resolvedAt()),
        ];
    }

    private static function hydrate(\stdClass $r): StrayPayment
    {
        return StrayPayment::restore(
            id: (string) $r->id,
            amount: Money::cents((int) $r->amount_cents),
            channel: PaymentChannel::from((string) $r->channel),
            paidAt: Time::required($r->paid_at),
            numRef: $r->num_ref === null ? null : (string) $r->num_ref,
            concept: $r->concept === null ? null : (string) $r->concept,
            trackingKey: $r->tracking_key === null ? null : (string) $r->tracking_key,
            reason: (string) $r->reason,
            receivedAt: Time::required($r->received_at),
            status: StrayStatus::from((string) $r->status),
            poolId: $r->pool_id === null ? null : (string) $r->pool_id,
            slotId: $r->slot_id === null ? null : (string) $r->slot_id,
            resolution: $r->resolution === null ? null : (string) $r->resolution,
            resolvedAt: Time::fromDb($r->resolved_at),
        );
    }
}
