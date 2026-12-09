<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\Clock;
use App\Application\Ports\PoolRepository;
use App\Domain\Pool;
use App\Domain\PoolKind;
use App\Domain\Slot;
use App\Domain\SlotStatus;

/**
 * Lo que ven las pantallas. La vista pública cuida la privacidad: en una cobranza nadie ve las
 * facturas de otros (cada cliente recibe la liga de su factura); en el regalo y las comidas solo
 * aparecen los cupos ya pagados.
 */
final readonly class GetPoolView
{
    public function __construct(private PoolRepository $pools, private Clock $clock) {}

    /** @return array<string, mixed> */
    public function execute(string $poolId, bool $organizer = false): array
    {
        $pool = $this->pools->find($poolId) ?? throw NotFound::of('la bolsa', $poolId);
        $now = $this->clock->now();
        $slots = array_values(array_filter($pool->slots(), fn (Slot $s): bool => $organizer || self::isPublic($pool, $s)));

        return [
            'id' => $pool->id,
            'kind' => $pool->kind->value,
            'kindLabel' => $pool->kind->label(),
            'title' => $pool->title,
            'description' => $pool->description,
            'status' => $pool->status()->value,
            'goalCents' => $pool->goal?->cents,
            'capacity' => $pool->capacity,
            'unitPriceCents' => $pool->unitPrice?->cents,
            'holdSeconds' => $pool->holdSeconds,
            'totals' => [
                'paidCents' => $pool->totalPaid()->cents,
                'outstandingCents' => $pool->totalOutstanding()->cents,
                'slotsPaid' => count(array_filter($pool->slots(), fn (Slot $s): bool => $s->isPaid())),
                'slots' => count($pool->slots()),
                'seatsAvailable' => $pool->kind === PoolKind::Workshop ? $pool->seatsAvailable($now) : null,
                'seatsPaid' => $pool->kind === PoolKind::Workshop ? $pool->seatsPaid() : null,
                'mealsAvailable' => $pool->kind === PoolKind::Meals ? $pool->mealsAvailable() : null,
                'mealsServed' => $pool->kind === PoolKind::Meals ? $pool->mealsServed() : null,
                'refundsPending' => count(array_filter($pool->slots(), fn (Slot $s): bool => $s->status() === SlotStatus::Overflow)),
            ],
            'slots' => array_map(fn (Slot $s): array => self::slot($s, $organizer || $pool->kind !== PoolKind::Invoices), $slots),
            'createdAt' => $pool->createdAt->format(DATE_ATOM),
            'completedAt' => $pool->completedAt()?->format(DATE_ATOM),
            'dedication' => $pool->dedication(),
        ];
    }

    /**
     * Un solo cupo (la liga personal de una factura o de una parte de la cuenta).
     *
     * @return array<string, mixed>
     */
    public function slotOf(string $poolId, string $slotId): array
    {
        $pool = $this->pools->find($poolId) ?? throw NotFound::of('la bolsa', $poolId);
        if (! $pool->hasSlot($slotId)) {
            throw NotFound::of('el cupo', $slotId);
        }

        return [
            'pool' => ['id' => $pool->id, 'kind' => $pool->kind->value, 'title' => $pool->title, 'status' => $pool->status()->value],
            'slot' => self::slot($pool->slot($slotId), true),
        ];
    }

    private static function isPublic(Pool $pool, Slot $slot): bool
    {
        return match ($pool->kind) {
            PoolKind::Split, PoolKind::Workshop => $slot->status() !== SlotStatus::Expired,
            PoolKind::Gift, PoolKind::Meals => $slot->isPaid(),
            PoolKind::Invoices => false,
        };
    }

    /** @return array<string, mixed> */
    private static function slot(Slot $s, bool $withNote): array
    {
        return [
            'id' => $s->id,
            'label' => $s->label,
            'note' => $withNote ? $s->note : null,
            'units' => $s->units,
            'status' => $s->status()->value,
            'dueCents' => $s->amountDue->cents,
            'paidCents' => $s->paid()->cents,
            'remainingCents' => $s->remaining()->cents,
            'reference' => $s->reference,
            'heldUntil' => $s->heldUntil()?->format(DATE_ATOM),
            'paidAt' => $s->paidAt()?->format(DATE_ATOM),
            'mealsAvailable' => $s->mealsAvailable(),
            'refundCents' => $s->refundDue()->cents,
            'refundedAt' => $s->refundedAt()?->format(DATE_ATOM),
        ];
    }
}
