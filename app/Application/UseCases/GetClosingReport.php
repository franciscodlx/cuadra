<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\PoolRepository;
use App\Application\Ports\StrayPaymentRepository;
use App\Domain\Money;
use App\Domain\Slot;
use App\Domain\SlotStatus;

/**
 * Reporte de cierre (ADR 0010): cada cupo con sus cargos de Pey, lo que falta, lo que hay que devolver y
 * una comprobación que no depende de la pantalla: la suma del libro de cargos (lo que dijo el banco) debe
 * ser igual a lo aplicado en los cupos. Si no cuadra, se dice.
 */
final readonly class GetClosingReport
{
    public function __construct(
        private PoolRepository $pools,
        private PaymentLedger $ledger,
        private StrayPaymentRepository $strays,
        private Clock $clock,
    ) {}

    /** @return array<string, mixed> */
    public function execute(string $poolId): array
    {
        $pool = $this->pools->find($poolId) ?? throw NotFound::of('la bolsa', $poolId);
        $charges = $this->ledger->listForPool($poolId);
        $bySlot = [];
        foreach ($charges as $charge) {
            $bySlot[$charge->slotId][] = $charge;
        }

        $slots = $pool->slots();
        $applied = Money::sum(array_map(fn (Slot $s): Money => $s->paid(), $slots));
        $collected = Money::sum(array_map(fn (LedgerEntry $c): Money => $c->amount, $charges));
        $refunds = array_values(array_filter($slots, fn (Slot $s): bool => ! $s->refundDue()->isZero()));
        $refundPending = Money::sum(array_map(fn (Slot $s): Money => $s->refundedAt() === null ? $s->refundDue() : Money::zero(), $refunds));
        $refundSettled = Money::sum(array_map(fn (Slot $s): Money => $s->refundedAt() !== null ? $s->refundDue() : Money::zero(), $refunds));
        $counted = array_values(array_filter($slots, fn (Slot $s): bool => ! in_array($s->status(), [SlotStatus::Expired, SlotStatus::Overflow], true)));
        $assigned = $this->strays->assignedToPool($poolId);
        $balanced = $collected->equals($applied);

        return [
            'pool' => [
                'id' => $pool->id,
                'title' => $pool->title,
                'kind' => $pool->kind->value,
                'kindLabel' => $pool->kind->label(),
                'status' => $pool->status()->value,
                'createdAt' => $pool->createdAt->format(DATE_ATOM),
                'completedAt' => $pool->completedAt()?->format(DATE_ATOM),
            ],
            'generatedAt' => $this->clock->now()->format(DATE_ATOM),
            'rows' => array_map(fn (Slot $s): array => [
                'slotId' => $s->id,
                'label' => $s->label,
                'note' => $s->note,
                'reference' => $s->reference,
                'status' => $s->status()->value,
                'dueCents' => $s->amountDue->cents,
                'paidCents' => $s->paid()->cents,
                'outstandingCents' => in_array($s->status(), [SlotStatus::Expired, SlotStatus::Overflow], true) ? 0 : $s->remaining()->cents,
                'refundCents' => $s->refundDue()->cents,
                'refundedAt' => $s->refundedAt()?->format(DATE_ATOM),
                'charges' => array_map(fn (LedgerEntry $c): array => [
                    'transactionId' => $c->transactionId,
                    'amountCents' => $c->amount->cents,
                    'channel' => $c->channel->value,
                    'paidAt' => $c->paidAt->format(DATE_ATOM),
                    'source' => $c->source,
                ], $bySlot[$s->id] ?? []),
            ], $slots),
            'totals' => [
                'dueCents' => Money::sum(array_map(fn (Slot $s): Money => $s->amountDue, $counted))->cents,
                'collectedCents' => $collected->cents,
                'chargesCount' => count($charges),
                'outstandingCents' => $pool->totalOutstanding()->cents,
                'refundPendingCents' => $refundPending->cents,
                'refundSettledCents' => $refundSettled->cents,
                'keptCents' => $collected->minusOrZero($refundPending->plus($refundSettled))->cents,
                'strayAssignedCount' => count($assigned),
            ],
            'checks' => [
                [
                    'ok' => $balanced,
                    'label' => $balanced
                        ? "Cuadra: {$collected->format()} en ".(count($charges) === 1 ? '1 cargo' : count($charges).' cargos').' de Pey = '.$applied->format().' aplicados a los cupos'
                        : "No cuadra: el banco reporta {$collected->format()} y los cupos suman {$applied->format()}",
                ],
                [
                    'ok' => $refundPending->isZero(),
                    'label' => $refundPending->isZero()
                        ? 'Sin devoluciones pendientes'
                        : "Falta devolver {$refundPending->format()} (".count(array_filter($refunds, fn (Slot $s): bool => $s->refundedAt() === null)).')',
                ],
            ],
            'balanced' => $balanced,
        ];
    }
}
