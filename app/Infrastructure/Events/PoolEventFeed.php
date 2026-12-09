<?php

declare(strict_types=1);

namespace App\Infrastructure\Events;

use App\Infrastructure\Persistence\Time;
use Illuminate\Database\ConnectionInterface;

/** Lectura de la bitácora: lo que pasó en la bolsa después de cierta secuencia. */
final readonly class PoolEventFeed
{
    public function __construct(private ConnectionInterface $db) {}

    /** @return list<array{sequence: int, type: string, payload: mixed, occurredAt: string}> */
    public function after(string $poolId, int $sequence, int $limit = 200): array
    {
        return array_values($this->db->table('pool_events')
            ->where('pool_id', $poolId)
            ->where('id', '>', $sequence)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (\stdClass $row): array => [
                'sequence' => (int) $row->id,
                'type' => (string) $row->type,
                'payload' => json_decode((string) $row->payload, true),
                'occurredAt' => Time::required($row->occurred_at)->format(DATE_ATOM),
            ])->all());
    }

    public function lastSequence(string $poolId): int
    {
        return (int) $this->db->table('pool_events')->where('pool_id', $poolId)->max('id');
    }
}
