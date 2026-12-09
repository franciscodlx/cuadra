<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\PoolRepository;
use App\Domain\Money;
use App\Domain\Pool;
use App\Domain\PoolKind;
use App\Domain\PoolStatus;
use App\Domain\Slot;
use App\Domain\SlotStatus;
use Illuminate\Database\ConnectionInterface;

/** La bolsa y sus cupos se guardan juntos (dentro de la UnitOfWork de quien llama). */
final readonly class DbPoolRepository implements PoolRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function find(string $id): ?Pool
    {
        $row = $this->db->table('pools')->where('id', $id)->first();
        if ($row === null) {
            return null;
        }
        $slots = [];
        foreach ($this->db->table('slots')->where('pool_id', $id)->orderBy('position')->get() as $s) {
            $slots[(string) $s->id] = new Slot(
                id: (string) $s->id,
                label: (string) $s->label,
                note: $s->note === null ? null : (string) $s->note,
                units: (int) $s->units,
                amountDue: Money::cents((int) $s->amount_due_cents),
                reference: (string) $s->reference,
                createdAt: Time::required($s->created_at),
                paid: Money::cents((int) $s->paid_cents),
                status: SlotStatus::from((string) $s->status),
                heldUntil: Time::fromDb($s->held_until),
                paidAt: Time::fromDb($s->paid_at),
                unitsServed: (int) $s->units_served,
                refundedAt: Time::fromDb($s->refunded_at),
            );
        }

        return new Pool(
            id: (string) $row->id,
            kind: PoolKind::from((string) $row->kind),
            title: (string) $row->title,
            description: $row->description === null ? null : (string) $row->description,
            goal: $row->goal_cents === null ? null : Money::cents((int) $row->goal_cents),
            capacity: $row->capacity === null ? null : (int) $row->capacity,
            unitPrice: $row->unit_price_cents === null ? null : Money::cents((int) $row->unit_price_cents),
            holdSeconds: (int) $row->hold_seconds,
            createdAt: Time::required($row->created_at),
            status: PoolStatus::from((string) $row->status),
            slots: $slots,
            completedAt: Time::fromDb($row->completed_at),
            dedication: $row->dedication === null ? null : (string) $row->dedication,
        );
    }

    public function save(Pool $pool): void
    {
        $this->db->table('pools')->upsert([[
            'id' => $pool->id,
            'kind' => $pool->kind->value,
            'title' => $pool->title,
            'description' => $pool->description,
            'status' => $pool->status()->value,
            'goal_cents' => $pool->goal?->cents,
            'capacity' => $pool->capacity,
            'unit_price_cents' => $pool->unitPrice?->cents,
            'hold_seconds' => $pool->holdSeconds,
            'created_at' => Time::toDb($pool->createdAt),
            'completed_at' => Time::toDb($pool->completedAt()),
            'dedication' => $pool->dedication(),
        ]], ['id'], ['status', 'completed_at', 'dedication']);

        $rows = [];
        foreach ($pool->slots() as $position => $slot) {
            $rows[] = [
                'id' => $slot->id,
                'pool_id' => $pool->id,
                'position' => $position,
                'label' => $slot->label,
                'note' => $slot->note,
                'units' => $slot->units,
                'amount_due_cents' => $slot->amountDue->cents,
                'paid_cents' => $slot->paid()->cents,
                'status' => $slot->status()->value,
                'reference' => $slot->reference,
                'held_until' => Time::toDb($slot->heldUntil()),
                'paid_at' => Time::toDb($slot->paidAt()),
                'units_served' => $slot->unitsServed(),
                'created_at' => Time::toDb($slot->createdAt),
                'refunded_at' => Time::toDb($slot->refundedAt()),
            ];
        }
        if ($rows !== []) {
            $this->db->table('slots')->upsert($rows, ['id'], ['paid_cents', 'status', 'held_until', 'paid_at', 'units_served', 'refunded_at']);
        }
    }

    public function idsWithHoldsDueBy(\DateTimeImmutable $now): array
    {
        return array_values($this->db->table('slots')
            ->where('status', SlotStatus::Held->value)
            ->where('held_until', '<=', $now->getTimestamp())
            ->distinct()
            ->pluck('pool_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all());
    }

    public function recent(int $limit): array
    {
        return array_values($this->db->table('pools')->orderByDesc('created_at')->limit($limit)->get()
            ->map(fn (\stdClass $row): array => [
                'id' => (string) $row->id,
                'kind' => (string) $row->kind,
                'title' => (string) $row->title,
                'status' => (string) $row->status,
                'createdAt' => Time::required($row->created_at)->format(DATE_ATOM),
            ])->all());
    }
}
