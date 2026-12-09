<?php

declare(strict_types=1);

namespace App\Application\Reconciliation;

use App\Domain\Money;
use App\Domain\PoolKind;

/** Un cupo que todavía espera dinero, con lo necesario para casarlo con un pago. */
final readonly class SlotCandidate
{
    public function __construct(
        public string $poolId,
        public string $poolTitle,
        public PoolKind $poolKind,
        public string $slotId,
        public string $label,
        public ?string $note,
        public string $reference,
        public Money $due,
        public Money $remaining,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'poolId' => $this->poolId,
            'poolTitle' => $this->poolTitle,
            'poolKind' => $this->poolKind->value,
            'slotId' => $this->slotId,
            'label' => $this->label,
            'note' => $this->note,
            'reference' => $this->reference,
            'dueCents' => $this->due->cents,
            'remainingCents' => $this->remaining->cents,
        ];
    }
}
