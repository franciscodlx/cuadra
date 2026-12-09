<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\WebhookInbox;
use Illuminate\Database\ConnectionInterface;

final readonly class DbWebhookInbox implements WebhookInbox
{
    public function __construct(private ConnectionInterface $db, private Clock $clock) {}

    public function has(string $deliveryId): bool
    {
        return $this->db->table('webhook_deliveries')->where('delivery_id', $deliveryId)->exists();
    }

    public function record(string $deliveryId, string $eventType, string $outcome, ?string $poolId = null): void
    {
        $this->db->table('webhook_deliveries')->insert([
            'delivery_id' => $deliveryId,
            'event_type' => $eventType,
            'outcome' => $outcome,
            'pool_id' => $poolId,
            'received_at' => Time::toDb($this->clock->now()),
        ]);
    }

    public function noteRepeat(string $deliveryId): void
    {
        $this->db->table('webhook_deliveries')->where('delivery_id', $deliveryId)->increment('repeats');
    }

    public function recent(int $limit, ?string $poolId = null): array
    {
        return array_values($this->db->table('webhook_deliveries')
            ->when($poolId !== null, fn ($q) => $q->where('pool_id', $poolId))
            ->orderByDesc('received_at')->limit($limit)->get()
            ->map(fn (\stdClass $row): array => [
                'deliveryId' => (string) $row->delivery_id,
                'eventType' => (string) $row->event_type,
                'outcome' => (string) $row->outcome,
                'repeats' => (int) $row->repeats,
                'receivedAt' => Time::required($row->received_at)->format(DATE_ATOM),
            ])->all());
    }
}
