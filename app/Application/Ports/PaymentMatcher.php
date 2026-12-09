<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\AgentFailed;
use App\Application\Reconciliation\SlotCandidate;
use App\Domain\StrayPayment;

/** Un modelo que sugiere a qué cupo pertenece un pago sin dueño. Solo sugiere: nunca aplica (ADR 0010). */
interface PaymentMatcher
{
    public function name(): string;

    /**
     * @param  list<SlotCandidate>  $candidates
     * @return list<array{slotId: string, reason: string}> En orden de probabilidad; vacío si ninguno es creíble.
     *
     * @throws AgentFailed
     */
    public function rank(StrayPayment $payment, array $candidates): array;
}
