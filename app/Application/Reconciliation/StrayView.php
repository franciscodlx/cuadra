<?php

declare(strict_types=1);

namespace App\Application\Reconciliation;

use App\Domain\StrayPayment;

/** Cómo ve quien organiza un pago sin dueño. */
final class StrayView
{
    /** @return array<string, mixed> */
    public static function of(StrayPayment $p): array
    {
        return [
            'id' => $p->id,
            'amountCents' => $p->amount->cents,
            'amountLabel' => $p->amount->format(),
            'channel' => $p->channel->value,
            'paidAt' => $p->paidAt->format(DATE_ATOM),
            'numRef' => $p->numRef,
            'concept' => $p->concept,
            'trackingKey' => $p->trackingKey,
            'reason' => $p->reason,
            'status' => $p->status()->value,
            'poolId' => $p->poolId(),
            'slotId' => $p->slotId(),
            'resolution' => $p->resolution(),
            'resolvedAt' => $p->resolvedAt()?->format(DATE_ATOM),
        ];
    }
}
