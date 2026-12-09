<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\SlotDirectory;
use App\Application\Reconciliation\SlotCandidate;
use App\Domain\Money;
use App\Domain\PoolKind;
use App\Domain\PoolStatus;
use App\Domain\SlotStatus;
use Illuminate\Database\ConnectionInterface;

/** Cupos de bolsas abiertas que todavía esperan dinero (pendientes, abonados o apartados). */
final readonly class DbSlotDirectory implements SlotDirectory
{
    public function __construct(private ConnectionInterface $db) {}

    public function openCandidates(int $limit): array
    {
        return $this->query(null, $limit);
    }

    public function openWithReference(string $reference): array
    {
        return $this->query($reference, 10);
    }

    /** @return list<SlotCandidate> */
    private function query(?string $reference, int $limit): array
    {
        return array_values($this->db->table('slots')
            ->when($reference !== null, fn ($q) => $q->where('slots.reference', $reference))
            ->join('pools', 'pools.id', '=', 'slots.pool_id')
            ->where('pools.status', PoolStatus::Open->value)
            ->whereIn('slots.status', [SlotStatus::Pending->value, SlotStatus::Partial->value, SlotStatus::Held->value])
            ->whereColumn('slots.paid_cents', '<', 'slots.amount_due_cents')
            ->orderByDesc('pools.created_at')->orderBy('slots.position')
            ->limit($limit)
            ->get(['slots.*', 'pools.title as pool_title', 'pools.kind as pool_kind'])
            ->map(fn (\stdClass $s): SlotCandidate => new SlotCandidate(
                poolId: (string) $s->pool_id,
                poolTitle: (string) $s->pool_title,
                poolKind: PoolKind::from((string) $s->pool_kind),
                slotId: (string) $s->id,
                label: (string) $s->label,
                note: $s->note === null ? null : (string) $s->note,
                reference: (string) $s->reference,
                due: Money::cents((int) $s->amount_due_cents),
                remaining: Money::cents((int) $s->amount_due_cents - (int) $s->paid_cents),
            ))->all());
    }
}
