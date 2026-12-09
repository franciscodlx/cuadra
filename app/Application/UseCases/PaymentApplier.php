<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\PoolRepository;
use App\Domain\PaymentRequest;

/**
 * Aplica un pago YA confirmado a su cupo. Es el único camino: lo usan el webhook y la
 * conciliación, así que «un cargo se cumple una sola vez» (ADR 0002) vale para los dos.
 * Debe llamarse dentro de una UnitOfWork; quien llama publica los eventos tras el commit.
 */
final readonly class PaymentApplier
{
    public function __construct(
        private PoolRepository $pools,
        private PaymentRequestRepository $requests,
        private PaymentLedger $ledger,
        private Clock $clock,
    ) {}

    public function apply(PaymentRequest $request, ConfirmedPayment $payment): ApplyResult
    {
        $pool = $this->pools->find($request->poolId);
        if ($pool === null || ! $pool->hasSlot($request->slotId)) {
            return new ApplyResult('unmatched');
        }

        // La base decide (llave primaria = transactionId), no una lectura previa.
        $fresh = $this->ledger->recordOnce(new LedgerEntry(
            transactionId: $payment->transactionId,
            paymentRequestId: $request->id,
            poolId: $pool->id,
            slotId: $request->slotId,
            amount: $payment->amount,
            channel: $payment->channel,
            paidAt: $payment->paidAt,
        ));
        if (! $fresh) {
            return new ApplyResult('duplicate');
        }

        $pool->applyPayment($request->slotId, $payment->amount, $this->clock->now());
        $this->pools->save($pool);
        // Un cobro personal se paga una vez; el QR del cupo deja de ofrecerse cuando el cupo quedó cubierto.
        if (! $request->paid && ($request->channel->isPersonal() || $pool->slot($request->slotId)->isPaid())) {
            $this->requests->save($request->markPaid());
        }

        return new ApplyResult('applied', $pool->releaseEvents());
    }
}
